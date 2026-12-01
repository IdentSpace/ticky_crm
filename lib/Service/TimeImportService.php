<?php

namespace OCA\TickyCRM\Service;

use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

class TimeImportService {
    private const QUEUE = 'ticky_time_import_queue';

    public function __construct(private IDBConnection $db) {}

    public function receive(string $source, array $entries): array {
        if (!array_is_list($entries) || $entries === [] || count($entries) > TimeExportService::BATCH_SIZE) {
            return ['error' => 'invalid_entries'];
        }
        $accepted = [];
        foreach ($entries as $entry) {
            if (!is_array($entry) || !$this->valid($entry) || isset($accepted[$entry['id']])) {
                return ['error' => 'invalid_entries'];
            }
            $accepted[$entry['id']] = true;
        }

        return $this->withSource($source, function () use ($source, $entries, $accepted): array {
            $pending = [];
            foreach ($entries as $entry) {
                $keys = ['source_instance_id' => $source, 'external_id' => $entry['id']];
                $mapping = $this->localAssignment($keys) ?? $this->mapping($source, $entry);
                if ($mapping === null) {
                    $payload = array_intersect_key($entry, array_flip([
                        'id', 'project_id', 'project_name', 'user_id', 'person_name', 'work_date', 'minutes',
                        'description', 'kind', 'started_at', 'ended_at', 'time_zone',
                    ]));
                    $this->db->setValues(self::QUEUE, $keys, [
                        'external_project_id' => $entry['project_id'],
                        'payload' => json_encode($payload, JSON_THROW_ON_ERROR),
                        'received_at' => gmdate('Y-m-d H:i:s'),
                    ]);
                    $pending[] = $entry['id'];
                } else {
                    $this->persist($source, $entry, $mapping);
                    $this->removePending($keys);
                }
            }
            return ['accepted' => array_keys($accepted), 'pending' => $pending];
        });
    }

    public function pending(): array {
        $q = $this->db->getQueryBuilder();
        $result = $q->select('w.source_instance_id', 'w.external_project_id', 'w.payload', 'w.received_at')
            ->selectAlias('s.name', 'source_name')
            ->from(self::QUEUE, 'w')
            ->leftJoin('w', 'ticky_import_sources', 's', $q->expr()->eq('s.id', 'w.source_instance_id'))
            ->orderBy('w.received_at', 'DESC')->addOrderBy('w.source_instance_id')->addOrderBy('w.external_id')
            ->executeQuery();
        $groups = [];
        try {
            while ($row = $result->fetch()) {
                $entry = json_decode($row['payload'], true, flags: JSON_THROW_ON_ERROR);
                unset($entry['cost_center']);
                $key = $row['source_instance_id'] . ':' . $row['external_project_id'];
                $groups[$key] ??= [
                    'source_instance_id' => $row['source_instance_id'],
                    'source_name' => $row['source_name'] ?? $row['source_instance_id'],
                    'external_project_id' => (int)$row['external_project_id'],
                    'project_name' => $entry['project_name'] ?? '',
                    'entries' => [],
                ];
                $groups[$key]['entries'][] = $entry + ['received_at' => $row['received_at']];
            }
        } finally {
            $result->closeCursor();
        }
        return array_values($groups);
    }

    public function resolve(string $source, int $externalProject, int $project, int $client): array {
        return $this->withSource($source, function () use ($source, $externalProject, $project, $client): array {
            $q = $this->db->getQueryBuilder();
            $result = $q->select('project_id')->from('ticky_project_clients')
                ->where($q->expr()->eq('project_id', $q->createNamedParameter($project, IQueryBuilder::PARAM_INT)))
                ->andWhere($q->expr()->eq('client_id', $q->createNamedParameter($client, IQueryBuilder::PARAM_INT)))
                ->executeQuery();
            try {
                if ($result->fetchOne() === false) {
                    return ['error' => 'invalid_project_client'];
                }
            } finally {
                $result->closeCursor();
            }
            $q = $this->db->getQueryBuilder();
            $scope = [
                'source_instance_id' => $source,
                'external_project_id' => $externalProject,
            ];
            $filter = $q->expr()->andX(
                $q->expr()->eq('source_instance_id', $q->createNamedParameter($source)),
                $q->expr()->eq('external_project_id', $q->createNamedParameter($externalProject, IQueryBuilder::PARAM_INT)),
            );
            $result = $q->select('payload')->from(self::QUEUE)->where($filter)->executeQuery();
            try {
                $rows = $result->fetchAll();
            } finally {
                $result->closeCursor();
            }
            if ($rows === []) {
                return ['error' => 'pending_missing'];
            }
            $this->db->setValues('ticky_project_mappings', $scope, [
                'internal_project_id' => $project,
                'preferred_client_id' => $client,
            ]);
            foreach ($rows as $row) {
                $entry = json_decode($row['payload'], true, flags: JSON_THROW_ON_ERROR);
                $keys = ['source_instance_id' => $source, 'external_id' => $entry['id']];
                $this->persist($source, $entry, $this->localAssignment($keys) ?? ['project_id' => $project, 'client_id' => $client]);
                $this->removePending($keys);
            }
            return ['imported' => count($rows)];
        });
    }

    public function resolveEntry(string $source, int $externalId, ?int $projectId, ?string $clientUuid, bool $allowUnassigned): array {
        return $this->withSource($source, function () use ($source, $externalId, $projectId, $clientUuid, $allowUnassigned): array {
            $assignment = $this->validateAssignment($projectId, $clientUuid, $allowUnassigned);
            if (isset($assignment['error'])) {
                return $assignment;
            }
            $keys = ['source_instance_id' => $source, 'external_id' => $externalId];
            $q = $this->db->getQueryBuilder();
            $q->select('payload')->from(self::QUEUE);
            $this->restrict($q, $keys);
            $payload = $this->firstValue($q);
            if ($payload === false) {
                return ['error' => 'pending_missing'];
            }
            $entry = json_decode($payload, true, flags: JSON_THROW_ON_ERROR);
            $this->persist($source, $entry, $assignment);
            $q = $this->db->getQueryBuilder();
            $q->update('ticky_time_entries')->set('import_assignment_overridden', $q->createNamedParameter(true, IQueryBuilder::PARAM_BOOL));
            $this->restrict($q, $keys);
            $q->executeStatement();
            $this->removePending($keys);
            return ['imported' => 1];
        });
    }

    public function changeAssignment(int $id, ?int $projectId, ?string $clientUuid, bool $allowUnassigned): array {
        $q = $this->db->getQueryBuilder();
        $q->select('source_instance_id')->from('ticky_time_entries')
            ->where($q->expr()->eq('id', $q->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
            ->andWhere($q->expr()->isNotNull('source_instance_id'));
        $source = $this->firstValue($q);
        if ($source === false) {
            return ['error' => 'import_missing'];
        }
        return $this->withSource($source, function () use ($id, $source, $projectId, $clientUuid, $allowUnassigned): array {
            $assignment = $this->validateAssignment($projectId, $clientUuid, $allowUnassigned);
            if (isset($assignment['error'])) {
                return $assignment;
            }
            $q = $this->db->getQueryBuilder();
            $q->update('ticky_time_entries')
                ->where($q->expr()->eq('id', $q->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
                ->andWhere($q->expr()->eq('source_instance_id', $q->createNamedParameter($source)))
                ->set('import_assignment_overridden', $q->createNamedParameter(true, IQueryBuilder::PARAM_BOOL));
            foreach ($assignment as $field => $value) {
                $q->set($field, $this->parameter($q, $value));
            }
            $q->executeStatement();
            return ['saved' => true];
        });
    }

    private function validateAssignment(?int $projectId, ?string $clientUuid, bool $allowUnassigned): array {
        if (($projectId === null || $clientUuid === null) && !$allowUnassigned) {
            return ['error' => 'assignment_confirmation_required'];
        }
        $clientId = null;
        if ($clientUuid !== null) {
            $q = $this->db->getQueryBuilder();
            $q->select('id')->from('ticky_clients')
                ->where($q->expr()->eq('uuid', $q->createNamedParameter($clientUuid)));
            $clientId = $this->firstValue($q);
            if ($clientId === false) {
                return ['error' => 'invalid_project_client'];
            }
            $clientId = (int)$clientId;
        }
        if ($projectId !== null) {
            $q = $this->db->getQueryBuilder();
            if ($clientId !== null) {
                $q->select('project_id')->from('ticky_project_clients')
                    ->where($q->expr()->eq('project_id', $q->createNamedParameter($projectId, IQueryBuilder::PARAM_INT)))
                    ->andWhere($q->expr()->eq('client_id', $q->createNamedParameter($clientId, IQueryBuilder::PARAM_INT)));
            } else {
                $q->select('id')->from('ticky_projects')
                    ->where($q->expr()->eq('id', $q->createNamedParameter($projectId, IQueryBuilder::PARAM_INT)));
            }
            if ($this->firstValue($q) === false) {
                return ['error' => 'invalid_project_client'];
            }
        }
        return ['project_id' => $projectId, 'client_id' => $clientId];
    }

    private function localAssignment(array $keys): ?array {
        $q = $this->db->getQueryBuilder();
        $q->select('project_id', 'client_id')->from('ticky_time_entries');
        $this->restrict($q, $keys);
        $q->andWhere($q->expr()->eq('import_assignment_overridden', $q->createNamedParameter(true, IQueryBuilder::PARAM_BOOL)));
        $result = $q->executeQuery();
        try {
            $row = $result->fetch();
            return $row === false ? null : array_map(static fn ($value) => $value === null ? null : (int)$value, $row);
        } finally {
            $result->closeCursor();
        }
    }

    private function firstValue(IQueryBuilder $query): mixed {
        $result = $query->executeQuery();
        try {
            return $result->fetchOne();
        } finally {
            $result->closeCursor();
        }
    }

    private function withSource(string $source, callable $action): array {
        $this->db->beginTransaction();
        try {
            $q = $this->db->getQueryBuilder();
            // Serialize receipt and resolution for one source, including on Nextcloud 32.
            $q->update('ticky_import_sources')->set('id', 'id')
                ->where($q->expr()->eq('id', $q->createNamedParameter($source)))
                ->executeStatement();
            $q = $this->db->getQueryBuilder();
            $result = $q->select('id')->from('ticky_import_sources')
                ->where($q->expr()->eq('id', $q->createNamedParameter($source)))
                ->executeQuery();
            try {
                $exists = $result->fetchOne() !== false;
            } finally {
                $result->closeCursor();
            }
            $outcome = $exists ? $action() : ['error' => 'source_missing'];
            $this->db->commit();
            return $outcome;
        } catch (\Throwable $error) {
            $this->db->rollBack();
            throw $error;
        }
    }

    private function removePending(array $keys): void {
        $q = $this->db->getQueryBuilder();
        $q->delete(self::QUEUE);
        $this->restrict($q, $keys);
        $q->executeStatement();
    }

    private function valid(array $entry): bool {
        foreach (['id', 'project_id', 'minutes'] as $field) {
            if (!is_int($entry[$field] ?? null) || $entry[$field] < ($field === 'minutes' ? 0 : 1)
                || $entry[$field] > 2147483647) {
                return false;
            }
        }
        foreach (['user_id' => 64, 'description' => 255, 'work_date' => 10, 'kind' => 10] as $field => $limit) {
            if (!is_string($entry[$field] ?? null) || mb_strlen($entry[$field]) > $limit) {
                return false;
            }
        }
        foreach (['started_at' => 20, 'ended_at' => 20, 'time_zone' => 64, 'project_name' => 255, 'person_name' => 255] as $field => $limit) {
            if (isset($entry[$field]) && (!is_string($entry[$field]) || mb_strlen($entry[$field]) > $limit)) {
                return false;
            }
        }
        if ($entry['user_id'] === '' || !in_array($entry['kind'], ['attendance', 'activity', 'break'], true)
            || !preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $entry['work_date'], $date)
            || !checkdate((int)$date[2], (int)$date[3], (int)$date[1])) {
            return false;
        }
        if (!isset($entry['started_at']) && !isset($entry['ended_at'])) {
            return true;
        }
        foreach (['started_at', 'ended_at'] as $field) {
            $instant = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z', $entry[$field] ?? '');
            if ($instant === false || $instant->format('Y-m-d\TH:i:s\Z') !== $entry[$field]) {
                return false;
            }
        }
        return $entry['started_at'] < $entry['ended_at']
            && in_array($entry['time_zone'] ?? '', \DateTimeZone::listIdentifiers(\DateTimeZone::ALL_WITH_BC), true);
    }

    private function mapping(string $source, array $entry): ?array {
        $q = $this->db->getQueryBuilder();
        $result = $q->select('m.internal_project_id', 'm.preferred_client_id', 'pc.client_id')
            ->from('ticky_project_mappings', 'm')
            ->innerJoin('m', 'ticky_project_clients', 'pc', $q->expr()->eq('pc.project_id', 'm.internal_project_id'))
            ->where($q->expr()->eq('m.source_instance_id', $q->createNamedParameter($source)))
            ->andWhere($q->expr()->eq('m.external_project_id', $q->createNamedParameter($entry['project_id'], IQueryBuilder::PARAM_INT)))
            ->orderBy('pc.client_id')->executeQuery();
        try {
            $matches = $result->fetchAll();
        } finally {
            $result->closeCursor();
        }
        if ($matches === []) {
            return null;
        }
        $project = (int)$matches[0]['internal_project_id'];
        $clients = array_map('intval', array_column($matches, 'client_id'));
        $preferred = (int)$matches[0]['preferred_client_id'];
        if (in_array($preferred, $clients, true)) {
            return ['project_id' => $project, 'client_id' => $preferred];
        }
        if (count($clients) === 1) {
            return ['project_id' => $project, 'client_id' => $clients[0]];
        }
        return null;
    }

    private function persist(string $source, array $entry, array $mapping): void {
        $fields = $mapping;
        foreach (['user_id', 'work_date', 'minutes', 'description', 'kind', 'started_at', 'ended_at', 'time_zone'] as $field) {
            $fields[$field] = $entry[$field] ?? null;
        }
        $name = trim($entry['person_name'] ?? '');
        $fields['external_person_name'] = $name !== '' ? $name : null;
        $keys = ['source_instance_id' => $source, 'external_id' => $entry['id']];
        $q = $this->db->getQueryBuilder();
        $q->select(...array_keys($fields))->from('ticky_time_entries');
        $this->restrict($q, $keys);
        $result = $q->executeQuery();
        try {
            $existing = $result->fetch();
        } finally {
            $result->closeCursor();
        }
        $now = gmdate('Y-m-d H:i:s');
        $q = $this->db->getQueryBuilder();
        if ($existing === false) {
            $values = [];
            foreach ($fields + $keys + ['imported_at' => $now] as $field => $value) {
                $values[$field] = $this->parameter($q, $value);
            }
            $q->insert('ticky_time_entries')->values($values)->executeStatement();
            return;
        }
        foreach (['project_id', 'client_id', 'minutes'] as $field) {
            $existing[$field] = $existing[$field] === null ? null : (int)$existing[$field];
        }
        if (!array_key_exists('person_name', $entry) && $existing['user_id'] === $fields['user_id']) {
            $fields['external_person_name'] = $existing['external_person_name'];
        }
        if ($existing === $fields) {
            return;
        }
        $q->update('ticky_time_entries');
        $this->restrict($q, $keys);
        foreach ($fields + ['last_import_update_at' => $now, 'reviewed_at' => null] as $field => $value) {
            $q->set($field, $this->parameter($q, $value));
        }
        $q->executeStatement();
    }

    private function parameter(IQueryBuilder $query, int|string|null $value) {
        $type = match (true) {
            is_int($value) => IQueryBuilder::PARAM_INT,
            $value === null => IQueryBuilder::PARAM_NULL,
            default => IQueryBuilder::PARAM_STR,
        };
        return $query->createNamedParameter($value, $type);
    }

    private function restrict(IQueryBuilder $query, array $keys): void {
        $query->where($query->expr()->eq('source_instance_id', $query->createNamedParameter($keys['source_instance_id'])))
            ->andWhere($query->expr()->eq('external_id', $query->createNamedParameter($keys['external_id'], IQueryBuilder::PARAM_INT)));
    }
}
