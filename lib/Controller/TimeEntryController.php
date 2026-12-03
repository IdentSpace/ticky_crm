<?php

namespace OCA\TickyCRM\Controller;

use OCA\TickyCRM\Service\ClientService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\DB\Exception as DatabaseException;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\IRequest;
use OCP\IGroupManager;
use OCP\IUserManager;
use OCP\IUserSession;

class TimeEntryController extends Controller {
    private const TABLE = 'ticky_time_entries';

    public function __construct(
        string $appName,
        IRequest $request,
        private ClientService $clients,
        private IDBConnection $db,
        private IUserSession $userSession,
        private IGroupManager $groupManager,
        private IUserManager $userManager,
    ) {
        parent::__construct($appName, $request);
    }

    #[NoAdminRequired]
    public function overview(): JSONResponse {
        return $this->listEntries();
    }

    #[NoAdminRequired]
    public function index(string $clientUuid): JSONResponse {
        try {
            $client = $this->clients->find($clientUuid);
        } catch (DoesNotExistException) {
            return new JSONResponse([], Http::STATUS_NOT_FOUND);
        }

        return $this->listEntries((int)$client->getId());
    }

    public function listOwnEntries(string $uid, string $from, string $to): JSONResponse {
        return $this->listEntries(null, $uid, $from, $to);
    }

    private function listEntries(?int $clientId = null, ?string $owner = null, ?string $from = null, ?string $to = null): JSONResponse {
        $uid = $owner ?? $this->userSession->getUser()?->getUID();
        $canManageImports = $uid !== null && $this->groupManager->isAdmin($uid);
        $query = $this->db->getQueryBuilder();
        $query->select('e.id', 'e.user_id', 'e.work_date', 'e.minutes', 'e.description', 'e.project_id', 'e.kind', 'e.started_at', 'e.ended_at', 'e.time_zone', 'e.stopped_at', 'e.locked_at')
            ->addSelect('e.activity_type_id', 'e.kind_id', 'e.source_instance_id', 'e.external_person_name')
            ->selectAlias('c.uuid', 'client_uuid')
            ->selectAlias('c.name', 'client_name')
            ->selectAlias('p.name', 'project_name')
            ->selectAlias('a.name', 'activity_type_name')
            ->from(self::TABLE, 'e')
            ->leftJoin('e', 'ticky_clients', 'c', $query->expr()->eq('e.client_id', 'c.id'))
            ->leftJoin('e', 'ticky_projects', 'p', $query->expr()->eq('e.project_id', 'p.id'))
            ->leftJoin('e', 'ticky_activity_types', 'a', $query->expr()->eq('e.activity_type_id', 'a.id'))
            ->orderBy('e.work_date', 'DESC')
            ->addOrderBy('e.started_at', 'DESC')
            ->addOrderBy('e.id', 'DESC');
        if ($clientId !== null) {
            $query->where($query->expr()->eq('e.client_id', $query->createNamedParameter($clientId, IQueryBuilder::PARAM_INT)));
        }
        if ($owner !== null) {
            $query->andWhere($query->expr()->eq('e.user_id', $query->createNamedParameter($owner)))
                ->andWhere($query->expr()->isNull('e.source_instance_id'))
                ->andWhere($query->expr()->orX($query->expr()->isNull('e.started_at'), $query->expr()->isNotNull('e.ended_at')))
                ->andWhere($query->expr()->gte('e.work_date', $query->createNamedParameter($from)))
                ->andWhere($query->expr()->lte('e.work_date', $query->createNamedParameter($to)));
        }
        $result = $query->executeQuery();
        try {
            $entries = [];
            $userNames = [];
            while ($row = $result->fetch()) {
                $personId = $row['user_id'];
                if ($row['source_instance_id'] === null && !array_key_exists($personId, $userNames)) {
                    $displayName = trim($this->userManager->get($personId)?->getDisplayName() ?? '');
                    $userNames[$personId] = $displayName !== '' ? $displayName : $personId;
                }
                $entries[] = [
                    'id' => (int)$row['id'],
                    'user_id' => $personId,
                    'person_name' => $row['source_instance_id'] === null ? $userNames[$personId] : ($row['external_person_name'] ?? $personId),
                    'person_key' => ($row['source_instance_id'] ?? 'local') . ':' . $personId,
                    'kind' => $row['kind'],
                    'kind_id' => $row['kind_id'] ?? $row['kind'],
                    'activity_type_id' => $row['activity_type_id'] === null ? null : (int)$row['activity_type_id'],
                    'activity_type_name' => $row['activity_type_name'],
                    'started_at' => $row['started_at'],
                    'ended_at' => $row['ended_at'],
                    'stopped_at' => $row['stopped_at'],
                    'time_zone' => $row['time_zone'],
                    'work_date' => $row['work_date'],
                    'minutes' => (int)$row['minutes'],
                    'description' => $row['description'],
                    'client_uuid' => $row['client_uuid'],
                    'client_name' => $row['client_name'],
                    'project_id' => $row['project_id'] === null ? null : (int)$row['project_id'],
                    'project_name' => $row['project_name'],
                    'locked_at' => $row['locked_at'],
                    'editable' => $row['locked_at'] === null && $row['source_instance_id'] === null && $row['user_id'] === $uid,
                    'can_edit_import_assignment' => $row['source_instance_id'] !== null && $canManageImports,
                ];
            }
            return new JSONResponse($entries);
        } finally {
            $result->closeCursor();
        }
    }

    #[NoAdminRequired]
    public function create(string $clientUuid, string $work_date, int $minutes, string $description, ?int $project_id = null): JSONResponse {
        return $this->save($clientUuid, null, $work_date, $minutes, $description, $project_id);
    }

    #[NoAdminRequired]
    public function update(string $clientUuid, int $id, string $work_date, int $minutes, string $description, ?int $project_id = null): JSONResponse {
        return $this->save($clientUuid, $id, $work_date, $minutes, $description, $project_id);
    }

    #[NoAdminRequired]
    public function delete(string $clientUuid, int $id): JSONResponse {
        $uid = $this->userSession->getUser()?->getUID();
        if ($uid === null) {
            return new JSONResponse([], Http::STATUS_UNAUTHORIZED);
        }
        try {
            $clientId = (int)$this->clients->find($clientUuid)->getId();
        } catch (DoesNotExistException) {
            return new JSONResponse([], Http::STATUS_NOT_FOUND);
        }
        $query = $this->db->getQueryBuilder();
        $query->delete(self::TABLE);
        $this->restrictToOwner($query, $clientId, $id, $uid);
        return new JSONResponse([], $query->executeStatement() ? Http::STATUS_NO_CONTENT : Http::STATUS_NOT_FOUND);
    }

    #[NoAdminRequired]
    public function createInterval(string $kind, string $started_at, string $ended_at, string $time_zone, ?string $client_uuid = null, ?int $project_id = null, string $description = '', ?int $activity_type_id = null, ?string $kind_id = null): JSONResponse {
        return $this->saveInterval($this->userSession->getUser()?->getUID(), null, $kind, $started_at, $ended_at, $time_zone, $client_uuid, $project_id, $description, $activity_type_id, $kind_id);
    }

    #[NoAdminRequired]
    public function updateInterval(int $id, string $kind, string $started_at, string $ended_at, string $time_zone, ?string $client_uuid = null, ?int $project_id = null, string $description = '', ?int $activity_type_id = null, ?string $kind_id = null): JSONResponse {
        return $this->saveInterval($this->userSession->getUser()?->getUID(), $id, $kind, $started_at, $ended_at, $time_zone, $client_uuid, $project_id, $description, $activity_type_id, $kind_id);
    }

    #[NoAdminRequired]
    public function startTimer(string $time_zone): JSONResponse {
        $uid = $this->userSession->getUser()?->getUID();
        if ($uid === null) {
            return new JSONResponse([], Http::STATUS_UNAUTHORIZED);
        }
        if (!$this->validZone($time_zone)) {
            return new JSONResponse(['error' => 'time_invalid_interval'], Http::STATUS_BAD_REQUEST);
        }
        $start = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $query = $this->db->getQueryBuilder();
        try {
            $query->insert(self::TABLE)->values([
                'user_id' => $query->createNamedParameter($uid),
                'timer_worker' => $query->createNamedParameter($uid),
                'started_at' => $query->createNamedParameter($start->format('Y-m-d\\TH:i:s\\Z')),
                'work_date' => $query->createNamedParameter($start->setTimezone(new \DateTimeZone($time_zone))->format('Y-m-d')),
                'time_zone' => $query->createNamedParameter($time_zone),
                'minutes' => $query->createNamedParameter(0, IQueryBuilder::PARAM_INT),
                'description' => $query->createNamedParameter(''),
            ])->executeStatement();
        } catch (DatabaseException $e) {
            if ($e->getReason() !== DatabaseException::REASON_UNIQUE_CONSTRAINT_VIOLATION) {
                throw $e;
            }
            return new JSONResponse(['error' => 'time_timer_exists'], Http::STATUS_CONFLICT);
        }
        return new JSONResponse([], Http::STATUS_CREATED);
    }

    #[NoAdminRequired]
    public function stopTimer(int $id): JSONResponse {
        $uid = $this->userSession->getUser()?->getUID();
        if ($uid === null) {
            return new JSONResponse([], Http::STATUS_UNAUTHORIZED);
        }
        $stop = gmdate('Y-m-d\\TH:i:s\\Z');
        $query = $this->db->getQueryBuilder();
        $query->update(self::TABLE)->set('stopped_at', $query->createNamedParameter($stop));
        $this->restrictToEditableEntry($query, $id, $uid);
        $query->andWhere($query->expr()->isNotNull('timer_worker'))
            ->andWhere($query->expr()->isNull('stopped_at'))
            ->andWhere($query->expr()->lt('started_at', $query->createNamedParameter($stop)));
        if ($query->executeStatement()) {
            return new JSONResponse([], Http::STATUS_NO_CONTENT);
        }
        $existing = $this->db->getQueryBuilder();
        $existing->select('stopped_at')->from(self::TABLE);
        $this->restrictToEditableEntry($existing, $id, $uid);
        $existing->andWhere($existing->expr()->isNotNull('timer_worker'))
            ->andWhere($existing->expr()->isNotNull('stopped_at'));
        return new JSONResponse([], $this->hasResult($existing) ? Http::STATUS_NO_CONTENT : Http::STATUS_CONFLICT);
    }

    #[NoAdminRequired]
    public function deleteInterval(int $id): JSONResponse {
        return $this->deleteEntry($id, false);
    }

    #[NoAdminRequired]
    public function discardTimer(int $id): JSONResponse {
        return $this->deleteEntry($id, true);
    }

    #[NoAdminRequired]
    public function finalize(int $id): JSONResponse {
        $uid = $this->userSession->getUser()?->getUID();
        if ($uid === null) {
            return new JSONResponse([], Http::STATUS_UNAUTHORIZED);
        }
        $lockedAt = gmdate('Y-m-d H:i:s');
        $query = $this->db->getQueryBuilder();
        $query->update(self::TABLE)
            ->set('locked_at', $query->createNamedParameter($lockedAt))
            ->set('locked_client_id', 'client_id')
            ->set('locked_project_id', 'project_id')
            ->set('locked_activity_type_id', 'activity_type_id');
        $this->restrictToEditableEntry($query, $id, $uid);
        $query->andWhere($query->expr()->orX(
            $query->expr()->isNull('started_at'),
            $query->expr()->isNotNull('ended_at'),
        ));
        return $query->executeStatement()
            ? new JSONResponse(['locked_at' => $lockedAt])
            : new JSONResponse([], Http::STATUS_NOT_FOUND);
    }

    private function deleteEntry(int $id, bool $timerOnly): JSONResponse {
        $uid = $this->userSession->getUser()?->getUID();
        if ($uid === null) {
            return new JSONResponse([], Http::STATUS_UNAUTHORIZED);
        }
        $query = $this->db->getQueryBuilder();
        $query->delete(self::TABLE);
        $this->restrictToEditableEntry($query, $id, $uid);
        if ($timerOnly) {
            $query->andWhere($query->expr()->isNotNull('timer_worker'));
        }
        return new JSONResponse([], $query->executeStatement() ? Http::STATUS_NO_CONTENT : Http::STATUS_NOT_FOUND);
    }

    private function parseInstant(string $value): ?\DateTimeImmutable {
        if (!preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}T(?:[01][0-9]|2[0-3]):[0-5][0-9]:[0-5][0-9](?:Z|[+-](?:[01][0-9]|2[0-3]):[0-5][0-9])$/D', $value)
            || str_ends_with($value, '-00:00')) {
            return null;
        }
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d\\TH:i:sP', $value);
        return $parsed !== false && \DateTimeImmutable::getLastErrors() === false ? $parsed : null;
    }

    private function validZone(string $zone): bool {
        return strlen($zone) <= 64 && in_array($zone, \DateTimeZone::listIdentifiers(\DateTimeZone::ALL_WITH_BC), true);
    }

    public function createPortalInterval(string $uid, string $start, string $end, string $zone, ?string $clientUuid, ?int $projectId, string $description): JSONResponse {
        return $this->saveInterval($uid, null, 'activity', $start, $end, $zone, $clientUuid, $projectId, $description, null, null);
    }

    private function saveInterval(?string $uid, ?int $id, string $kind, string $start, string $end, string $zone, ?string $clientUuid, ?int $projectId, string $description, ?int $activityTypeId, ?string $kindId): JSONResponse {
        if ($uid === null) {
            return new JSONResponse([], Http::STATUS_UNAUTHORIZED);
        }
        $started = $this->parseInstant($start);
        $ended = $this->parseInstant($end);
        $legacyWithoutInterval = $id !== null && $start === '' && $end === '';
        $description = trim($description);
        if (!in_array($kind, ['attendance', 'activity', 'break'], true)
            || (!$legacyWithoutInterval && ($started === null || $ended === null || $ended <= $started))
            || !$this->validZone($zone) || mb_strlen($description) > 255) {
            return new JSONResponse(['error' => 'time_invalid_interval'], Http::STATUS_BAD_REQUEST);
        }
        try {
            $clientId = $clientUuid === null ? null : (int)$this->clients->find($clientUuid)->getId();
        } catch (DoesNotExistException) {
            return new JSONResponse([], Http::STATUS_NOT_FOUND);
        }
        if ($projectId !== null && ($clientId === null || !$this->projectAvailable($clientId, $projectId, $id, $uid))) {
            return new JSONResponse(['error' => 'time_invalid_project'], Http::STATUS_BAD_REQUEST);
        }
        $effectiveKindId = $kindId ?? $kind;
        $keepCategory = false;
        if ($id !== null && $kindId === null && $activityTypeId === null
            && !array_key_exists('activity_type_id', $this->request->getParams())) {
            $existingKind = $this->db->getQueryBuilder();
            $existingKind->select('kind_id')->from(self::TABLE);
            $this->restrictToEditableEntry($existingKind, $id, $uid);
            $existingKind->andWhere($existingKind->expr()->eq('kind', $existingKind->createNamedParameter($kind)));
            $result = $existingKind->executeQuery();
            try {
                $existing = $result->fetch();
                if ($existing !== false) {
                    $effectiveKindId = $existing['kind_id'] ?? $kind;
                    $keepCategory = true;
                }
            } finally {
                $result->closeCursor();
            }
        }
        if ($kindId !== null) {
            $kindQuery = $this->db->getQueryBuilder();
            $kindQuery->select('id')->from('ticky_time_kinds')
                ->where($kindQuery->expr()->eq('id', $kindQuery->createNamedParameter($kindId)))
                ->andWhere($kindQuery->expr()->eq('base_kind', $kindQuery->createNamedParameter($kind)));
            if (!$this->hasResult($kindQuery)) {
                return new JSONResponse(['error' => 'time_kind_invalid'], Http::STATUS_BAD_REQUEST);
            }
        }
        if ($activityTypeId !== null) {
            $typeQuery = $this->db->getQueryBuilder();
            $typeQuery->select('id')->from('ticky_activity_types')
                ->where($typeQuery->expr()->eq('id', $typeQuery->createNamedParameter($activityTypeId, IQueryBuilder::PARAM_INT)))
                ->andWhere($typeQuery->expr()->eq('kind_id', $typeQuery->createNamedParameter($effectiveKindId)));
            if (!$this->hasResult($typeQuery)) {
                return new JSONResponse(['error' => 'activity_type_invalid'], Http::STATUS_BAD_REQUEST);
            }
        }

        $query = $this->db->getQueryBuilder();
        $values = [];
        $fields = [
            'kind' => $kind,
            'kind_id' => $effectiveKindId,
            'description' => $description,
            'client_id' => $clientId,
            'project_id' => $projectId,
        ];
        if ($started !== null && $ended !== null) {
            $utc = new \DateTimeZone('UTC');
            $fields += [
                'started_at' => $started->setTimezone($utc)->format('Y-m-d\\TH:i:s\\Z'),
                'ended_at' => $ended->setTimezone($utc)->format('Y-m-d\\TH:i:s\\Z'),
                'time_zone' => $zone,
                'work_date' => $started->setTimezone(new \DateTimeZone($zone))->format('Y-m-d'),
                'minutes' => intdiv($ended->getTimestamp() - $started->getTimestamp(), 60),
                'timer_worker' => null,
                'stopped_at' => null,
            ];
        }
        foreach ($fields as $field => $value) {
            $type = is_int($value) ? IQueryBuilder::PARAM_INT : ($value === null ? IQueryBuilder::PARAM_NULL : IQueryBuilder::PARAM_STR);
            $values[$field] = $query->createNamedParameter($value, $type);
        }
        if (!$keepCategory) {
            $values['activity_type_id'] = $query->createNamedParameter(
                $activityTypeId,
                $activityTypeId === null ? IQueryBuilder::PARAM_NULL : IQueryBuilder::PARAM_INT
            );
        }
        if ($id === null) {
            $query->insert(self::TABLE)->values($values + ['user_id' => $query->createNamedParameter($uid)])->executeStatement();
            return new JSONResponse([], Http::STATUS_CREATED);
        }

        $query->update(self::TABLE);
        foreach ($values as $column => $parameter) {
            $query->set($column, $parameter);
        }
        $this->restrictToEditableEntry($query, $id, $uid);
        if ($legacyWithoutInterval) {
            $query->andWhere($query->expr()->isNull('started_at'))->andWhere($query->expr()->isNull('ended_at'));
        }
        if (!$query->executeStatement()) {
            $existing = $this->db->getQueryBuilder();
            $existing->select('id')->from(self::TABLE);
            $this->restrictToEditableEntry($existing, $id, $uid);
            if ($legacyWithoutInterval) {
                $existing->andWhere($existing->expr()->isNull('started_at'))->andWhere($existing->expr()->isNull('ended_at'));
            }
            if (!$this->hasResult($existing)) {
                return new JSONResponse([], Http::STATUS_NOT_FOUND);
            }
        }
        return new JSONResponse([], Http::STATUS_NO_CONTENT);
    }

    private function save(string $clientUuid, ?int $id, string $date, int $minutes, string $description, ?int $projectId): JSONResponse {
        $uid = $this->userSession->getUser()?->getUID();
        if ($uid === null) {
            return new JSONResponse([], Http::STATUS_UNAUTHORIZED);
        }
        $description = trim($description);
        if (!preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D', $date, $parts)
            || !checkdate((int)$parts[2], (int)$parts[3], (int)$parts[1])
            || $minutes < 1 || $minutes > 1440 || $description === '' || mb_strlen($description) > 255) {
            return new JSONResponse([], Http::STATUS_BAD_REQUEST);
        }
        try {
            $clientId = (int)$this->clients->find($clientUuid)->getId();
        } catch (DoesNotExistException) {
            return new JSONResponse([], Http::STATUS_NOT_FOUND);
        }

        $query = $this->db->getQueryBuilder();
        $values = [
            'work_date' => $query->createNamedParameter($date),
            'minutes' => $query->createNamedParameter($minutes, IQueryBuilder::PARAM_INT),
            'description' => $query->createNamedParameter($description),
        ];
        if ($id === null || array_key_exists('project_id', $this->request->getParams())) {
            if ($projectId !== null && !$this->projectAvailable($clientId, $projectId, $id, $uid)) {
                return new JSONResponse(['error' => 'time_invalid_project'], Http::STATUS_BAD_REQUEST);
            }
            $values['project_id'] = $query->createNamedParameter(
                $projectId,
                $projectId === null ? IQueryBuilder::PARAM_NULL : IQueryBuilder::PARAM_INT
            );
        }
        if ($id === null) {
            $query->insert(self::TABLE)->values($values + [
                'client_id' => $query->createNamedParameter($clientId, IQueryBuilder::PARAM_INT),
                'user_id' => $query->createNamedParameter($uid),
            ])->executeStatement();
            return new JSONResponse([], Http::STATUS_CREATED);
        }

        $query->update(self::TABLE);
        foreach ($values as $column => $value) {
            $query->set($column, $value);
        }
        $this->restrictToOwner($query, $clientId, $id, $uid);
        $query->andWhere($query->expr()->isNull('started_at'));
        if (!$query->executeStatement()) {
            // Some databases report zero changed rows when the submitted values already match.
            $existing = $this->db->getQueryBuilder();
            $existing->select('id')->from(self::TABLE);
            $this->restrictToOwner($existing, $clientId, $id, $uid);
            if (!$this->hasResult($existing)) {
                return new JSONResponse([], Http::STATUS_NOT_FOUND);
            }
            $existing->andWhere($existing->expr()->isNull('started_at'));
            if (!$this->hasResult($existing)) {
                return new JSONResponse(['error' => 'time_interval_required'], Http::STATUS_CONFLICT);
            }
        }
        return new JSONResponse([], Http::STATUS_NO_CONTENT);
    }

    private function restrictToOwner(IQueryBuilder $query, int $clientId, int $id, string $uid): void {
        $this->restrictToEditableEntry($query, $id, $uid);
        $query->andWhere($query->expr()->eq('client_id', $query->createNamedParameter($clientId, IQueryBuilder::PARAM_INT)));
    }

    private function restrictToEditableEntry(IQueryBuilder $query, int $id, string $uid): void {
        $query->where($query->expr()->eq('id', $query->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
            ->andWhere($query->expr()->eq('user_id', $query->createNamedParameter($uid)))
            ->andWhere($query->expr()->isNull('source_instance_id'))
            ->andWhere($query->expr()->isNull('locked_at'));
    }

    private function projectAvailable(int $clientId, int $projectId, ?int $id, string $uid): bool {
        $links = $this->db->getQueryBuilder();
        $links->select('project_id')->from('ticky_project_clients')
            ->where($links->expr()->eq('client_id', $links->createNamedParameter($clientId, IQueryBuilder::PARAM_INT)))
            ->andWhere($links->expr()->eq('project_id', $links->createNamedParameter($projectId, IQueryBuilder::PARAM_INT)));
        if ($this->hasResult($links)) {
            return true;
        }
        if ($id === null) {
            return false;
        }

        // Existing entries retain their attribution when the customer is removed from the project.
        $entry = $this->db->getQueryBuilder();
        $entry->select('id')->from(self::TABLE);
        $this->restrictToOwner($entry, $clientId, $id, $uid);
        $entry->andWhere($entry->expr()->eq('project_id', $entry->createNamedParameter($projectId, IQueryBuilder::PARAM_INT)));
        return $this->hasResult($entry);
    }

    private function hasResult(IQueryBuilder $query): bool {
        $result = $query->executeQuery();
        try {
            return $result->fetchOne() !== false;
        } finally {
            $result->closeCursor();
        }
    }
}
