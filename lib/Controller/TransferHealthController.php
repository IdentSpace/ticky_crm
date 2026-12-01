<?php

namespace OCA\TickyCRM\Controller;

use OCA\TickyCRM\Service\TimeImportService;
use OCP\App\IAppManager;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IDBConnection;
use OCP\IRequest;

class TransferHealthController extends Controller {
    public function __construct(
        string $appName,
        IRequest $request,
        private IDBConnection $db,
        private IAppManager $appManager,
        private TimeImportService $imports,
    ) {
        parent::__construct($appName, $request);
    }

    #[PublicPage]
    #[NoCSRFRequired]
    #[AnonRateLimit(limit: 30, period: 60)]
    public function check(): JSONResponse {
        if ($this->source() === null) {
            return $this->unauthorized();
        }
        $version = $this->appManager->getAppVersion('ticky_crm');
        return new JSONResponse(['app' => 'ticky_crm', 'version' => $version], 200, ['Cache-Control' => 'no-store']);
    }

    #[PublicPage]
    #[NoCSRFRequired]
    #[AnonRateLimit(limit: 30, period: 60)]
    public function receive(array $entries = []): JSONResponse {
        $source = $this->source();
        if ($source === null) {
            return $this->unauthorized();
        }
        $result = $this->imports->receive($source, $entries);
        return new JSONResponse($result, isset($result['error']) ? 422 : 200, ['Cache-Control' => 'no-store']);
    }

    private function source(): ?string {
        $authorization = $this->request->getHeader('Authorization');
        if (preg_match('/\ABearer ([a-f0-9]{64})\z/i', $authorization, $matches) === 1) {
            $query = $this->db->getQueryBuilder();
            $result = $query->select('id')->from('ticky_import_sources')
                ->where($query->expr()->eq('token_hash', $query->createNamedParameter(hash('sha256', $matches[1]))))
                ->executeQuery();
            try {
                $id = $result->fetchOne();
                return $id === false ? null : $id;
            } finally {
                $result->closeCursor();
            }
        }
        return null;
    }

    private function unauthorized(): JSONResponse {
        return new JSONResponse(['error' => 'invalid_token'], 401, [
            'Cache-Control' => 'no-store',
            'WWW-Authenticate' => 'Bearer realm="Ticky CRM"',
        ]);
    }
}
