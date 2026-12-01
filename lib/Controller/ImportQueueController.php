<?php

namespace OCA\TickyCRM\Controller;

use OCA\TickyCRM\Service\ProjectService;
use OCA\TickyCRM\Service\TimeImportService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IDBConnection;
use OCP\IRequest;

class ImportQueueController extends Controller {
    public function __construct(
        string $appName,
        IRequest $request,
        private TimeImportService $imports,
        private ProjectService $projects,
        private IDBConnection $db,
    ) {
        parent::__construct($appName, $request);
    }

    public function index(): JSONResponse {
        $groups = $this->imports->pending();
        $clients = [];
        if ($groups !== []) {
            $q = $this->db->getQueryBuilder();
            $result = $q->select('id', 'uuid', 'name')->from('ticky_clients')
                ->orderBy('name')->addOrderBy('id')->executeQuery();
            try {
                $clients = $result->fetchAll();
            } finally {
                $result->closeCursor();
            }
        }
        return new JSONResponse([
            'groups' => $groups,
            'projects' => $groups === [] ? [] : $this->projects->all(),
            'clients' => $clients,
        ], 200, ['Cache-Control' => 'no-store']);
    }

    public function resolve(string $source_instance_id, int $external_project_id, int $project_id, int $client_id): JSONResponse {
        return $this->response($this->imports->resolve($source_instance_id, $external_project_id, $project_id, $client_id));
    }

    public function resolveEntry(string $source_instance_id, int $external_id, ?int $project_id = null, ?string $client_uuid = null, bool $allow_unassigned = false): JSONResponse {
        return $this->response($this->imports->resolveEntry($source_instance_id, $external_id, $project_id, $client_uuid, $allow_unassigned));
    }

    public function changeAssignment(int $id, ?int $project_id = null, ?string $client_uuid = null, bool $allow_unassigned = false): JSONResponse {
        return $this->response($this->imports->changeAssignment($id, $project_id, $client_uuid, $allow_unassigned));
    }

    private function response(array $result): JSONResponse {
        $status = match ($result['error'] ?? null) {
            'source_missing', 'pending_missing', 'import_missing' => 404,
            'invalid_project_client', 'assignment_confirmation_required' => 400,
            default => 200,
        };
        return new JSONResponse($result, $status);
    }
}
