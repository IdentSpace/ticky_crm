<?php

namespace OCA\TickyCRM\Service;

use OCA\TickyCRM\DB\ClientMapper;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

class ProjectService {
    private const PROJECTS = 'ticky_projects';
    private const LINKS = 'ticky_project_clients';

    public function __construct(private IDBConnection $db, private ClientMapper $clients) {}

    public function all(): array {
        $query = $this->db->getQueryBuilder();
        $query->select('p.id', 'p.number', 'p.name', 'p.description', 'c.uuid')
            ->from(self::PROJECTS, 'p')
            ->leftJoin('p', self::LINKS, 'pc', $query->expr()->eq('p.id', 'pc.project_id'))
            ->leftJoin('pc', 'ticky_clients', 'c', $query->expr()->eq('pc.client_id', 'c.id'))
            ->orderBy('p.name', 'ASC')->addOrderBy('p.id', 'ASC');
        $result = $query->executeQuery();
        $projects = [];
        try {
            while ($row = $result->fetch()) {
                $id = (int)$row['id'];
                $projects[$id] ??= [
                    'id' => $id,
                    'number' => $row['number'],
                    'name' => $row['name'],
                    'description' => $row['description'],
                    'client_uuids' => [],
                ];
                if ($row['uuid'] !== null) {
                    $projects[$id]['client_uuids'][] = $row['uuid'];
                }
            }
        } finally {
            $result->closeCursor();
        }
        return array_values($projects);
    }

    public function save(?int $id, array $input): array {
        $fields = [];
        foreach (['number' => 64, 'name' => 255, 'description' => 10000] as $field => $limit) {
            $value = $input[$field] ?? ($field === 'description' ? '' : null);
            if (!is_string($value)) {
                throw new \InvalidArgumentException($field);
            }
            $value = trim($value);
            if (mb_strlen($value) > $limit || ($value === '' && $field !== 'description')) {
                throw new \InvalidArgumentException($field);
            }
            $fields[$field] = $value;
        }
        $uuids = $input['client_uuids'] ?? [];
        if (!is_array($uuids)) {
            throw new \InvalidArgumentException('client_uuids');
        }

        $this->db->beginTransaction();
        try {
            $clients = [];
            foreach ($uuids as $uuid) {
                if (!is_string($uuid) || $uuid === '' || strlen($uuid) > 36) {
                    throw new \InvalidArgumentException('client_uuids');
                }
                $client = $this->clients->findByUuid($uuid, false);
                $clients[(int)$client->getId()] = $client->getUuid();
            }

            $query = $this->db->getQueryBuilder();
            if ($id === null) {
                $query->insert(self::PROJECTS)->values(array_map(fn (string $value) => $query->createNamedParameter($value), $fields))
                    ->executeStatement();
                $id = (int)$query->getLastInsertId();
            } else {
                $query->update(self::PROJECTS)
                    ->where($query->expr()->eq('id', $query->createNamedParameter($id, IQueryBuilder::PARAM_INT)));
                foreach ($fields as $field => $value) {
                    $query->set($field, $query->createNamedParameter($value));
                }
                if (!$query->executeStatement()) {
                    $check = $this->db->getQueryBuilder();
                    $check->select('id')->from(self::PROJECTS)
                        ->where($check->expr()->eq('id', $check->createNamedParameter($id, IQueryBuilder::PARAM_INT)));
                    $result = $check->executeQuery();
                    try {
                        if ($result->fetchOne() === false) {
                            throw new DoesNotExistException('Project not found');
                        }
                    } finally {
                        $result->closeCursor();
                    }
                }
                $links = $this->db->getQueryBuilder();
                $links->delete(self::LINKS)
                    ->where($links->expr()->eq('project_id', $links->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
                    ->executeStatement();
            }

            foreach (array_keys($clients) as $clientId) {
                $link = $this->db->getQueryBuilder();
                $link->insert(self::LINKS)->values([
                    'project_id' => $link->createNamedParameter($id, IQueryBuilder::PARAM_INT),
                    'client_id' => $link->createNamedParameter($clientId, IQueryBuilder::PARAM_INT),
                ])->executeStatement();
            }
            $this->db->commit();
            return $fields + ['id' => $id, 'client_uuids' => array_values($clients)];
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    public function delete(int $id): bool {
        $query = $this->db->getQueryBuilder();
        return $query->delete(self::PROJECTS)
            ->where($query->expr()->eq('id', $query->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
            ->executeStatement() > 0;
    }
}
