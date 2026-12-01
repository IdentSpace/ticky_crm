<?php

namespace OCA\TickyCRM\Controller;

use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\LocalServerException;
use OCP\IConfig;
use OCP\IGroupManager;
use OCP\IDBConnection;
use OCP\IRequest;
use OCP\IUserSession;
use OCP\Security\ICrypto;

class TransferSettingsController extends Controller {
    public function __construct(
        string $appName,
        IRequest $request,
        private IDBConnection $db,
        private ICrypto $crypto,
        private IClientService $clientService,
        private IConfig $config,
        private IGroupManager $groups,
        private IUserSession $session,
    ) {
        parent::__construct($appName, $request);
    }

    public function index(): JSONResponse {
        $query = $this->db->getQueryBuilder();
        $result = $query->select('id', 'name')->from('ticky_import_sources')->orderBy('name')->executeQuery();
        try {
            $sources = $result->fetchAll();
        } finally {
            $result->closeCursor();
        }
        $query = $this->db->getQueryBuilder();
        $result = $query->select('id')->from('ticky_import_sources')
            ->where($query->expr()->isNotNull('token_hash'))->executeQuery();
        try {
            $activeIds = array_fill_keys(array_column($result->fetchAll(), 'id'), true);
        } finally {
            $result->closeCursor();
        }
        foreach ($sources as &$source) {
            $source['active'] = isset($activeIds[$source['id']]);
        }
        unset($source);
        $query = $this->db->getQueryBuilder();
        $result = $query->select('id', 'name', 'base_url')->from('ticky_export_targets')->orderBy('name')->executeQuery();
        try {
            return new JSONResponse(['sources' => $sources, 'targets' => $result->fetchAll()]);
        } finally {
            $result->closeCursor();
        }
    }

    #[NoAdminRequired]
    public function overviewActions(): JSONResponse {
        $uid = $this->session->getUser()?->getUID();
        $canManage = $uid !== null && $this->groups->isAdmin($uid);
        return new JSONResponse([
            'can_manage' => $canManage,
            'has_export_target' => $canManage && $this->hasRows('ticky_export_targets', 'id'),
            'has_pending_imports' => $canManage && $this->hasRows('ticky_time_import_queue', 'source_instance_id'),
        ], 200, ['Cache-Control' => 'no-store']);
    }

    private function hasRows(string $table, string $column): bool {
        $query = $this->db->getQueryBuilder();
        $result = $query->select($column)->from($table)->setMaxResults(1)->executeQuery();
        try {
            return $result->fetchOne() !== false;
        } finally {
            $result->closeCursor();
        }
    }

    public function createSource(string $name): JSONResponse {
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 120) {
            return new JSONResponse([], 400);
        }
        $id = bin2hex(random_bytes(16));
        $token = bin2hex(random_bytes(32));
        $query = $this->db->getQueryBuilder();
        $query->insert('ticky_import_sources')->values([
            'id' => $query->createNamedParameter($id),
            'name' => $query->createNamedParameter($name),
            'token_hash' => $query->createNamedParameter(hash('sha256', $token)),
        ])->executeStatement();
        return $this->tokenResponse($token, 201);
    }

    public function rotateSource(string $id): JSONResponse {
        $token = bin2hex(random_bytes(32));
        if (!$this->updateSourceToken($id, hash('sha256', $token))) {
            return new JSONResponse([], 404);
        }
        return $this->tokenResponse($token);
    }

    public function revokeSource(string $id): JSONResponse {
        $this->updateSourceToken($id, null);
        return new JSONResponse([], 204);
    }

    public function saveTarget(string $name, string $base_url, string $token, ?string $id = null): JSONResponse {
        $name = trim($name);
        $baseUrl = rtrim(trim($base_url), '/');
        $url = parse_url($baseUrl);
        $token = trim($token);
        if ($name === '' || mb_strlen($name) > 120
            || strlen($baseUrl) > 2048 || filter_var($baseUrl, FILTER_VALIDATE_URL) === false
            || strtolower($url['scheme'] ?? '') !== 'https' || empty($url['host'])
            || isset($url['user']) || isset($url['pass']) || isset($url['query']) || isset($url['fragment'])
            || preg_match('/\A[a-f0-9]{64}\z/', $token) !== 1) {
            return new JSONResponse([], 400);
        }

        $query = $this->db->getQueryBuilder();
        $values = [
            'name' => $query->createNamedParameter($name),
            'base_url' => $query->createNamedParameter($baseUrl),
            'encrypted_token' => $query->createNamedParameter($this->crypto->encrypt($token)),
        ];
        if ($id === null) {
            $query->insert('ticky_export_targets')->values($values + [
                'id' => $query->createNamedParameter(bin2hex(random_bytes(16))),
            ])->executeStatement();
            return new JSONResponse([], 201);
        }

        $query->update('ticky_export_targets')
            ->where($query->expr()->eq('id', $query->createNamedParameter($id)));
        foreach ($values as $column => $value) {
            $query->set($column, $value);
        }
        return new JSONResponse([], $query->executeStatement() ? 200 : 404);
    }

    public function testTarget(string $id): JSONResponse {
        $query = $this->db->getQueryBuilder();
        $result = $query->select('base_url', 'encrypted_token')->from('ticky_export_targets')
            ->where($query->expr()->eq('id', $query->createNamedParameter($id)))->executeQuery();
        try {
            $target = $result->fetch();
        } finally {
            $result->closeCursor();
        }
        if ($target === false) {
            return new JSONResponse(['error' => 'target_missing'], 404);
        }

        $baseUrl = $target['base_url'];
        $localTarget = $this->config->getSystemValueString('ticky_crm_local_transfer_target', '');
        try {
            $response = $this->clientService->newClient()->get($baseUrl . '/index.php/apps/ticky_crm/api/v1/transfers/health', [
                'headers' => [
                    'Authorization' => 'Bearer ' . $this->crypto->decrypt($target['encrypted_token']),
                    'Accept' => 'application/json',
                ],
                'connect_timeout' => 4,
                'timeout' => 8,
                'allow_redirects' => false,
                'http_errors' => false,
                'nextcloud' => ['allow_local_address' => $baseUrl === $localTarget],
            ]);
        } catch (LocalServerException) {
            return new JSONResponse(['error' => 'local_target_blocked'], 502);
        } catch (\Exception) {
            return new JSONResponse(['error' => 'target_unreachable'], 502);
        }

        $status = $response->getStatusCode();
        $data = json_decode((string)$response->getBody(), true);
        if ($status === 401 && ($data['error'] ?? null) === 'invalid_token') {
            return new JSONResponse(['error' => 'target_token_invalid'], 502);
        }
        if ($status === 429) {
            return new JSONResponse(['error' => 'target_rate_limited'], 502);
        }
        $version = $data['version'] ?? null;
        if ($status !== 200 || ($data['app'] ?? null) !== 'ticky_crm'
            || !is_string($version) || preg_match('/\A[0-9][0-9A-Za-z.+-]{0,63}\z/', $version) !== 1) {
            return new JSONResponse(['error' => 'target_invalid_response'], 502);
        }
        return new JSONResponse(['version' => $version]);
    }

    private function updateSourceToken(string $id, ?string $hash): bool {
        $query = $this->db->getQueryBuilder();
        return $query->update('ticky_import_sources')
            ->set('token_hash', $query->createNamedParameter($hash))
            ->where($query->expr()->eq('id', $query->createNamedParameter($id)))
            ->executeStatement() > 0;
    }

    private function tokenResponse(string $token, int $status = 200): JSONResponse {
        return new JSONResponse(['token' => $token], $status, ['Cache-Control' => 'no-store']);
    }
}
