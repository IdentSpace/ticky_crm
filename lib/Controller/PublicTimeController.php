<?php

namespace OCA\TickyCRM\Controller;

use OCA\TickyCRM\DB\ClientMapper;
use OCA\TickyCRM\Service\AccessService;
use OCA\TickyCRM\Service\ProjectService;
use OCA\TickyCRM\Service\PublicTimeSession;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\Attribute\UseSession;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IRequest;

class PublicTimeController extends Controller {
    public function __construct(
        string $appName,
        IRequest $request,
        private PublicTimeSession $portal,
        private TimeEntryController $entries,
        private AccessService $access,
        private ClientMapper $clients,
        private ProjectService $projects,
    ) {
        parent::__construct($appName, $request);
    }

    #[PublicPage]
    #[NoCSRFRequired]
    public function index(): TemplateResponse {
        $response = new TemplateResponse($this->appName, 'public-time', [], TemplateResponse::RENDER_AS_PUBLIC);
        $response->addHeader('Cache-Control', 'no-store');
        return $response;
    }

    #[PublicPage]
    #[UseSession]
    public function state(): JSONResponse {
        $uid = $this->portal->userId();
        $clients = [];
        $projects = [];
        if ($uid !== null && $this->access->canAccess($uid)) {
            foreach ($this->clients->findAllClients() as $client) {
                $clients[] = ['uuid' => $client->getUuid(), 'name' => $client->getName()];
            }
            foreach ($this->projects->all() as $project) {
                $projects[] = array_intersect_key($project, array_flip(['id', 'name', 'number', 'client_uuids']));
            }
        }
        return $this->respond(['authenticated' => $uid !== null, 'clients' => $clients, 'projects' => $projects]);
    }

    #[PublicPage]
    #[UseSession]
    #[AnonRateLimit(limit: 5, period: 900)]
    #[UserRateLimit(limit: 5, period: 900)]
    public function requestCode(string $email): JSONResponse {
        $email = trim($email);
        if (strlen($email) <= 254 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false) {
            $this->portal->requestCode($email);
        }
        return $this->respond([], Http::STATUS_ACCEPTED);
    }

    #[PublicPage]
    #[UseSession]
    #[AnonRateLimit(limit: 20, period: 900)]
    #[UserRateLimit(limit: 20, period: 900)]
    public function verify(string $code): JSONResponse {
        if (!$this->portal->verify($code)) {
            return $this->respond(['error' => 'public_time_invalid_code'], Http::STATUS_BAD_REQUEST);
        }
        return $this->respond([]);
    }

    #[PublicPage]
    #[UseSession]
    public function logout(): JSONResponse {
        $this->portal->logout();
        return $this->respond([]);
    }

    #[PublicPage]
    #[UseSession]
    public function entries(string $from, string $to): JSONResponse {
        $uid = $this->portal->userId();
        if ($uid === null) {
            return $this->respond([], Http::STATUS_UNAUTHORIZED);
        }
        if (!$this->validDate($from) || !$this->validDate($to) || $from > $to) {
            return $this->respond(['error' => 'public_time_invalid_range'], Http::STATUS_BAD_REQUEST);
        }
        $response = $this->entries->listOwnEntries($uid, $from, $to);
        $response->addHeader('Cache-Control', 'no-store');
        return $response;
    }

    #[PublicPage]
    #[UseSession]
    public function create(string $started_at, string $ended_at, string $time_zone, string $description = '', ?string $client_uuid = null, ?int $project_id = null): JSONResponse {
        $uid = $this->portal->userId();
        if ($uid === null) {
            return $this->respond([], Http::STATUS_UNAUTHORIZED);
        }
        if (($client_uuid !== null || $project_id !== null) && !$this->access->canAccess($uid)) {
            return $this->respond([], Http::STATUS_FORBIDDEN);
        }
        $response = $this->entries->createPortalInterval($uid, $started_at, $ended_at, $time_zone, $client_uuid, $project_id, $description);
        $response->addHeader('Cache-Control', 'no-store');
        return $response;
    }

    private function respond(array $data, int $status = Http::STATUS_OK): JSONResponse {
        return new JSONResponse($data, $status, ['Cache-Control' => 'no-store']);
    }

    private function validDate(string $date): bool {
        return preg_match('/\A([0-9]{4})-([0-9]{2})-([0-9]{2})\z/', $date, $parts) === 1
            && checkdate((int)$parts[2], (int)$parts[3], (int)$parts[1]);
    }
}
