<?php

namespace OCA\TickyCRM\Service;

use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\Http\Client\IClientService;
use OCP\IConfig;
use OCP\IDBConnection;
use OCP\IUserManager;
use OCP\Security\ICrypto;

class TimeExportService {
    private const EXPORTS = 'ticky_time_entry_exports';
    public const BATCH_SIZE = 100;

    public function __construct(
        private IDBConnection $db,
        private IClientService $clients,
        private IConfig $config,
        private ICrypto $crypto,
        private IUserManager $users,
    ) {}

    public function batch(int $ruleId): ?array {
        $q = $this->db->getQueryBuilder();
        $result = $q->select('r.client_id', 'r.project_id', 'r.target_instance_id', 't.base_url', 't.encrypted_token')
            ->selectAlias('t.name', 'target_name')
            ->from('ticky_time_export_rules', 'r')
            ->innerJoin('r', 'ticky_export_targets', 't', $q->expr()->eq('t.id', 'r.target_instance_id'))
            ->where($q->expr()->eq('r.id', $q->createNamedParameter($ruleId, IQueryBuilder::PARAM_INT)))
            ->executeQuery();
        try {
            $rule = $result->fetch();
        } finally {
            $result->closeCursor();
        }
        if ($rule === false) {
            return null;
        }

        $q = $this->db->getQueryBuilder();
        $result = $q->select('e.id', 'e.user_id', 'e.work_date', 'e.minutes', 'e.description', 'e.project_id',
            'e.kind', 'e.started_at', 'e.ended_at', 'e.time_zone', 'x.confirmed_payload_hash')
            ->selectAlias('p.name', 'project_name')
            ->from('ticky_time_entries', 'e')
            ->innerJoin('e', 'ticky_projects', 'p', $q->expr()->eq('p.id', 'e.project_id'))
            ->leftJoin('e', self::EXPORTS, 'x', $q->expr()->andX(
                $q->expr()->eq('x.time_entry_id', 'e.id'),
                $q->expr()->eq('x.target_instance_id', $q->createNamedParameter($rule['target_instance_id'])),
            ))
            ->where($q->expr()->eq('e.client_id', $q->createNamedParameter((int)$rule['client_id'], IQueryBuilder::PARAM_INT)))
            ->andWhere($q->expr()->eq('e.project_id', $q->createNamedParameter((int)$rule['project_id'], IQueryBuilder::PARAM_INT)))
            ->andWhere($q->expr()->isNull('e.source_instance_id'))
            ->andWhere($q->expr()->isNull('e.timer_worker'))
            ->andWhere($q->expr()->orX($q->expr()->isNull('e.started_at'), $q->expr()->isNotNull('e.ended_at')))
            ->orderBy('e.work_date')->addOrderBy('e.id')->executeQuery();
        $entries = [];
        $names = [];
        $more = false;
        try {
            while ($row = $result->fetch()) {
                $confirmed = $row['confirmed_payload_hash'];
                unset($row['confirmed_payload_hash']);
                foreach (['id', 'project_id', 'minutes'] as $field) {
                    $row[$field] = (int)$row[$field];
                }
                $uid = $row['user_id'];
                $name = $names[$uid] ??= mb_substr(trim($this->users->get($uid)?->getDisplayName() ?? ''), 0, 255);
                if ($name !== '' && $name !== $uid) {
                    $row['person_name'] = $name;
                }
                if ($confirmed !== null && $this->matchesConfirmation($row, $confirmed)) {
                    continue;
                }
                if (count($entries) === self::BATCH_SIZE) {
                    $more = true;
                    break;
                }
                $entries[] = $row;
            }
        } finally {
            $result->closeCursor();
        }

        $fingerprint = $this->hash([$ruleId, $rule, $entries]);
        return ['rule' => $rule, 'entries' => $entries, 'fingerprint' => $fingerprint, 'more' => $more];
    }

    public function send(array $batch): array {
        $rule = $batch['rule'];
        $entries = $batch['entries'];
        $pending = [];
        try {
            $response = $this->clients->newClient()->post($rule['base_url'] . '/index.php/apps/ticky_crm/api/v1/transfers/time-entries', [
                'headers' => [
                    'Authorization' => 'Bearer ' . $this->crypto->decrypt($rule['encrypted_token']),
                    'Accept' => 'application/json',
                ],
                'json' => ['entries' => $entries],
                'connect_timeout' => 4,
                'timeout' => 20,
                'allow_redirects' => false,
                'http_errors' => false,
                'nextcloud' => ['allow_local_address' => $rule['base_url'] === $this->config->getSystemValueString('ticky_crm_local_transfer_target', '')],
            ]);
            $body = json_decode((string)$response->getBody(), true);
            $ids = array_column($entries, 'id');
            $pending = $body['pending'] ?? [];
            $validPending = is_array($pending) && array_is_list($pending)
                && $pending === array_values(array_intersect($ids, $pending));
            $error = match (true) {
                $response->getStatusCode() === 200 && ($body['accepted'] ?? null) === $ids && $validPending => null,
                $response->getStatusCode() === 401 => 'transfer_send_token',
                ($body['error'] ?? null) === 'mapping_missing' => 'transfer_send_mapping',
                default => 'transfer_send_rejected',
            };
        } catch (\Exception) {
            $error = 'transfer_send_unreachable';
        }

        $now = gmdate('Y-m-d H:i:s');
        foreach ($entries as $entry) {
            $keys = ['time_entry_id' => $entry['id'], 'target_instance_id' => $rule['target_instance_id']];
            $values = ['last_attempt_at' => $now, 'last_error' => $error];
            if ($error === null) {
                $values += ['confirmed_at' => $now, 'confirmed_payload_hash' => $this->hash($entry)];
            }
            $this->db->insertIgnoreConflict(self::EXPORTS, $keys);
            $q = $this->db->getQueryBuilder();
            $q->update(self::EXPORTS)
                ->where($q->expr()->eq('time_entry_id', $q->createNamedParameter($entry['id'], IQueryBuilder::PARAM_INT)))
                ->andWhere($q->expr()->eq('target_instance_id', $q->createNamedParameter($rule['target_instance_id'])));
            foreach ($values as $column => $value) {
                $q->set($column, $q->createNamedParameter($value, $value === null ? IQueryBuilder::PARAM_NULL : IQueryBuilder::PARAM_STR));
            }
            $q->executeStatement();
        }
        return $error === null ? ['sent' => count($entries), 'pending' => count($pending)] : ['error' => $error];
    }

    private function hash(array $data): string {
        return hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));
    }

    private function matchesConfirmation(array $entry, string $confirmed): bool {
        if ($confirmed === $this->hash($entry)) {
            return true;
        }
        // Earlier payloads had a nullable cost center immediately before the project name.
        $previousPayload = [];
        foreach ($entry as $key => $value) {
            if ($key === 'project_name') {
                $previousPayload['cost_center'] = null;
            }
            $previousPayload[$key] = $value;
        }
        return $confirmed === $this->hash($previousPayload);
    }
}
