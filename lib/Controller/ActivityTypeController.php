<?php

namespace OCA\TickyCRM\Controller;

use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\DB\Exception as DatabaseException;
use OCP\IDBConnection;
use OCP\IRequest;
use OCP\IGroupManager;
use OCP\IUserSession;

class ActivityTypeController extends Controller {
    public function __construct(
        string $appName,
        IRequest $request,
        private IDBConnection $db,
        private IUserSession $session,
        private IGroupManager $groups,
    ) {
        parent::__construct($appName, $request);
    }

    #[NoAdminRequired]
    public function index(): JSONResponse {
        $uid = $this->session->getUser()?->getUID();
        $query = $this->db->getQueryBuilder();
        $result = $query->select('id', 'name', 'kind_id')->from('ticky_activity_types')->orderBy('name', 'ASC')->executeQuery();
        try {
            $types = [];
            while ($row = $result->fetch()) {
                $types[] = ['id' => (int)$row['id'], 'name' => $row['name'], 'kind_id' => $row['kind_id'] ?? 'activity'];
            }
        } finally {
            $result->closeCursor();
        }
        $query = $this->db->getQueryBuilder();
        $result = $query->select('id', 'name', 'base_kind')->from('ticky_time_kinds')->orderBy('id', 'ASC')->executeQuery();
        try {
            return new JSONResponse(['types' => $types, 'kinds' => $result->fetchAll(), 'can_manage' => $uid !== null && $this->groups->isAdmin($uid)]);
        } finally {
            $result->closeCursor();
        }
    }

    public function create(string $name, string $kind_id = 'activity'): JSONResponse {
        $name = trim($name);
        $nameKey = mb_strtolower($name);
        if ($name === '' || mb_strlen($name) > 120 || mb_strlen($nameKey) > 120) {
            return new JSONResponse(['error' => 'activity_type_invalid'], Http::STATUS_BAD_REQUEST);
        }
        if (!$this->findKind($kind_id)) {
            return new JSONResponse(['error' => 'time_kind_invalid'], Http::STATUS_BAD_REQUEST);
        }
        $query = $this->db->getQueryBuilder();
        try {
            $query->insert('ticky_activity_types')->values([
                'name' => $query->createNamedParameter($name),
                'name_key' => $query->createNamedParameter($nameKey),
                'kind_id' => $query->createNamedParameter($kind_id),
            ])->executeStatement();
        } catch (DatabaseException $error) {
            if ($error->getReason() !== DatabaseException::REASON_UNIQUE_CONSTRAINT_VIOLATION) {
                throw $error;
            }
            return new JSONResponse(['error' => 'activity_type_duplicate'], Http::STATUS_CONFLICT);
        }
        return new JSONResponse(['id' => $query->getLastInsertId(), 'name' => $name, 'kind_id' => $kind_id], Http::STATUS_CREATED);
    }

    public function createKind(string $name, string $base_kind): JSONResponse {
        if (!in_array($base_kind, ['attendance', 'activity', 'break'], true)) {
            return new JSONResponse(['error' => 'time_kind_invalid'], Http::STATUS_BAD_REQUEST);
        }
        return $this->saveKind(bin2hex(random_bytes(16)), $name, $base_kind);
    }

    public function updateKind(string $id, string $name): JSONResponse {
        if (!$this->findKind($id)) {
            return new JSONResponse(['error' => 'time_kind_invalid'], Http::STATUS_NOT_FOUND);
        }
        return $this->saveKind($id, $name, null);
    }

    private function saveKind(string $id, string $name, ?string $baseKind): JSONResponse {
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 120) {
            return new JSONResponse(['error' => 'time_kind_invalid'], Http::STATUS_BAD_REQUEST);
        }
        $query = $this->db->getQueryBuilder();
        $key = $query->createNamedParameter($id);
        $label = $query->createNamedParameter($name);
        if ($baseKind === null) {
            $query->update('ticky_time_kinds')->set('name', $label)->where($query->expr()->eq('id', $key));
        } else {
            $query->insert('ticky_time_kinds')->values([
                'id' => $key,
                'name' => $label,
                'base_kind' => $query->createNamedParameter($baseKind),
            ]);
        }
        try {
            $query->executeStatement();
        } catch (DatabaseException $error) {
            if ($error->getReason() !== DatabaseException::REASON_UNIQUE_CONSTRAINT_VIOLATION) {
                throw $error;
            }
            return new JSONResponse(['error' => 'time_kind_duplicate'], Http::STATUS_CONFLICT);
        }
        return new JSONResponse($this->findKind($id), $baseKind === null ? Http::STATUS_OK : Http::STATUS_CREATED);
    }

    private function findKind(string $id): ?array {
        $query = $this->db->getQueryBuilder();
        $result = $query->select('id', 'name', 'base_kind')->from('ticky_time_kinds')
            ->where($query->expr()->eq('id', $query->createNamedParameter($id)))->executeQuery();
        try {
            return $result->fetch() ?: null;
        } finally {
            $result->closeCursor();
        }
    }
}
