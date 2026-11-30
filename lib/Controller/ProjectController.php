<?php

namespace OCA\TickyCRM\Controller;

use OCA\TickyCRM\Service\ProjectService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\DB\Exception as DatabaseException;
use OCP\IRequest;

class ProjectController extends Controller {
    public function __construct(string $appName, IRequest $request, private ProjectService $service) {
        parent::__construct($appName, $request);
    }

    #[NoAdminRequired]
    public function index(): JSONResponse {
        return new JSONResponse($this->service->all());
    }

    #[NoAdminRequired]
    public function create(): JSONResponse {
        return $this->save(null);
    }

    #[NoAdminRequired]
    public function update(int $id): JSONResponse {
        return $this->save($id);
    }

    #[NoAdminRequired]
    public function delete(int $id): JSONResponse {
        if (!$this->service->delete($id)) {
            return new JSONResponse([], Http::STATUS_NOT_FOUND);
        }
        return new JSONResponse([], Http::STATUS_NO_CONTENT);
    }

    private function save(?int $id): JSONResponse {
        try {
            $project = $this->service->save($id, $this->request->getParams());
            return new JSONResponse($project, $id === null ? Http::STATUS_CREATED : Http::STATUS_OK);
        } catch (\InvalidArgumentException) {
            return new JSONResponse(['error' => 'project_invalid'], Http::STATUS_BAD_REQUEST);
        } catch (DoesNotExistException) {
            return new JSONResponse(['error' => 'project_missing'], Http::STATUS_NOT_FOUND);
        } catch (DatabaseException $e) {
            if ($e->getReason() === DatabaseException::REASON_UNIQUE_CONSTRAINT_VIOLATION) {
                return new JSONResponse(['error' => 'project_duplicate_number'], Http::STATUS_CONFLICT);
            }
            throw $e;
        }
    }
}
