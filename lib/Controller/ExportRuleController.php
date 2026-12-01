<?php

namespace OCA\TickyCRM\Controller;

use OCA\TickyCRM\Service\ProjectService;
use OCA\TickyCRM\Service\TimeExportService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\JSONResponse;
use OCP\DB\Exception as DatabaseException;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\IRequest;

class ExportRuleController extends Controller {
    private const TABLE = 'ticky_time_export_rules';

    public function __construct(
        string $appName,
        IRequest $request,
        private IDBConnection $db,
        private ProjectService $projects,
        private TimeExportService $exports,
    ) {
        parent::__construct($appName, $request);
    }

    public function index(): JSONResponse {
        $query = $this->db->getQueryBuilder();
        $result = $query->select('id', 'client_id', 'project_id', 'target_instance_id')
            ->from(self::TABLE)->orderBy('id')->executeQuery();
        try {
            $rules = $result->fetchAll();
        } finally {
            $result->closeCursor();
        }
        $query = $this->db->getQueryBuilder();
        $result = $query->select('id', 'uuid', 'name')->from('ticky_clients')
            ->orderBy('name')->addOrderBy('id')->executeQuery();
        try {
            $clients = $result->fetchAll();
        } finally {
            $result->closeCursor();
        }
        return new JSONResponse(['rules' => $rules, 'clients' => $clients, 'projects' => $this->projects->all()]);
    }

    public function create(int $client_id, int $project_id, string $target_instance_id): JSONResponse {
        return $this->save(null, $client_id, $project_id, $target_instance_id);
    }

    public function preview(int $id): JSONResponse {
        $batch = $this->exports->batch($id);
        if ($batch === null) {
            return new JSONResponse(['error' => 'transfer_rule_invalid_target'], 404);
        }
        return new JSONResponse([
            'entries' => $batch['entries'],
            'target' => $batch['rule']['target_name'],
            'fingerprint' => $batch['fingerprint'],
            'more' => $batch['more'],
        ], 200, ['Cache-Control' => 'no-store']);
    }

    public function transfer(int $id, string $fingerprint): JSONResponse {
        $batch = $this->exports->batch($id);
        if ($batch === null || !hash_equals($batch['fingerprint'], $fingerprint)) {
            return new JSONResponse(['error' => 'transfer_preview_changed'], 409);
        }
        if ($batch['entries'] === []) {
            return new JSONResponse(['sent' => 0, 'pending' => 0]);
        }
        $result = $this->exports->send($batch);
        return new JSONResponse($result, isset($result['error']) ? 502 : 200);
    }

    public function update(int $id, int $client_id, int $project_id, string $target_instance_id): JSONResponse {
        return $this->save($id, $client_id, $project_id, $target_instance_id);
    }

    public function delete(int $id): JSONResponse {
        $query = $this->db->getQueryBuilder();
        $affected = $query->delete(self::TABLE)
            ->where($query->expr()->eq('id', $query->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
            ->executeStatement();
        return new JSONResponse([], $affected > 0 ? 204 : 404);
    }

    private function save(?int $id, int $clientId, int $projectId, string $targetId): JSONResponse {
        $query = $this->db->getQueryBuilder();
        $query->select('project_id')->from('ticky_project_clients')
            ->where($query->expr()->eq('client_id', $query->createNamedParameter($clientId, IQueryBuilder::PARAM_INT)))
            ->andWhere($query->expr()->eq('project_id', $query->createNamedParameter($projectId, IQueryBuilder::PARAM_INT)));
        if (!$this->exists($query)) {
            return new JSONResponse(['error' => 'rule_invalid_project'], 400);
        }
        $query = $this->db->getQueryBuilder();
        $query->select('id')->from('ticky_export_targets')
            ->where($query->expr()->eq('id', $query->createNamedParameter($targetId)));
        if (!$this->exists($query)) {
            return new JSONResponse(['error' => 'rule_invalid_target'], 400);
        }

        $query = $this->db->getQueryBuilder();
        $values = [
            'client_id' => $query->createNamedParameter($clientId, IQueryBuilder::PARAM_INT),
            'project_id' => $query->createNamedParameter($projectId, IQueryBuilder::PARAM_INT),
            'target_instance_id' => $query->createNamedParameter($targetId),
        ];
        try {
            if ($id === null) {
                $query->insert(self::TABLE)->values($values)->executeStatement();
                return new JSONResponse([], 201);
            }
            $query->update(self::TABLE)
                ->where($query->expr()->eq('id', $query->createNamedParameter($id, IQueryBuilder::PARAM_INT)));
            foreach ($values as $column => $value) {
                $query->set($column, $value);
            }
            if ($query->executeStatement() === 0) {
                $query = $this->db->getQueryBuilder();
                $query->select('id')->from(self::TABLE)
                    ->where($query->expr()->eq('id', $query->createNamedParameter($id, IQueryBuilder::PARAM_INT)));
                if (!$this->exists($query)) {
                    return new JSONResponse([], 404);
                }
            }
            return new JSONResponse([]);
        } catch (DatabaseException $e) {
            if ($e->getReason() === DatabaseException::REASON_UNIQUE_CONSTRAINT_VIOLATION) {
                return new JSONResponse(['error' => 'rule_duplicate'], 409);
            }
            throw $e;
        }
    }

    private function exists(IQueryBuilder $query): bool {
        $result = $query->executeQuery();
        try {
            return $result->fetchOne() !== false;
        } finally {
            $result->closeCursor();
        }
    }
}
