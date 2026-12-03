<?php
namespace OCA\TickyCRM\Middleware;

use OCP\AppFramework\Middleware;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http;
use OCP\IUserSession;
use OCA\TickyCRM\Service\AccessService;
use OCA\TickyCRM\Controller\TransferHealthController;
use OCA\TickyCRM\Controller\PublicTimeController;

class AccessMiddleware extends Middleware {

    public function __construct(
        private IUserSession $userSession,
        private AccessService $accessService
    ) {}

    public function beforeController($controller, $methodName): void {
        if ($controller instanceof PublicTimeController
            || ($controller instanceof TransferHealthController && in_array($methodName, ['check', 'receive'], true))) {
            return;
        }
        $user = $this->userSession->getUser();
        $uid  = $user?->getUID();

        if (!$this->accessService->canAccess($uid)) {
            throw new \Exception('Forbidden', Http::STATUS_FORBIDDEN);
        }
    }

    public function afterException($controller, $methodName, \Exception $exception): JSONResponse {
        if ((int)$exception->getCode() === Http::STATUS_FORBIDDEN) {
            return new JSONResponse([
                'error'   => 'Forbidden',
                'message' => 'Du hast keine Berechtigung für Ticky CRM.',
            ], Http::STATUS_FORBIDDEN);
        }

        throw $exception;
    }
}
