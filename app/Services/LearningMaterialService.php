<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\UnsignedBigIntId;
use App\Models\LearningMaterial;
use App\Validators\LearningMaterialValidator;
use DomainException;
use UnexpectedValueException;

final class LearningMaterialService
{
    public function __construct(
        private readonly LearningMaterial $materials,
        private readonly LearningMaterialValidator $validator,
        private readonly AuthService $auth
    ) {
    }

    public function createArticleDraft(array $input): int|string
    {
        return $this->createDraft('article', $input);
    }

    public function createYouTubeDraft(array $input): int|string
    {
        return $this->createDraft('youtube', $input);
    }

    public function createExternalResourceDraft(array $input): int|string
    {
        return $this->createDraft('external_resource', $input);
    }

    public function updateForAdmin(int|string $materialId, array $input): ?array
    {
        $this->requireAdministratorId();
        $existing = $this->materials->findForAdminById($materialId);
        if ($existing === null) {
            return null;
        }
        if (!is_string($existing['status'] ?? null)) {
            throw new UnexpectedValueException('Stored material has an invalid publication status.');
        }

        $input['status'] = $existing['status'];
        $validated = $this->validator->validate($input, $existing);
        if ($this->materials->updateForAdmin($materialId, $validated) === null) {
            return null;
        }

        return $this->materials->findForAdminById($materialId);
    }

    public function publishForAdmin(int|string $materialId): bool
    {
        $this->requireAdministratorId();
        $material = $this->materials->findForAdminById($materialId);
        if ($material === null) {
            return false;
        }

        $this->validator->validate($material);

        return $this->materials->setPublicationStatus($materialId, 'published');
    }

    public function unpublishForAdmin(int|string $materialId): bool
    {
        $this->requireAdministratorId();

        return $this->materials->setPublicationStatus($materialId, 'draft');
    }

    public function deleteForAdmin(int|string $materialId): bool
    {
        $this->requireAdministratorId();

        return $this->materials->deleteForAdmin($materialId);
    }

    public function findPublishedBySlug(string $slug): ?array
    {
        return $this->materials->findPublishedBySlug($slug);
    }

    public function findPublishedById(int|string $materialId): ?array
    {
        return $this->materials->findPublishedById($materialId);
    }

    /** @return array{materials: array, total: int, page: int, page_size: int, pages: int, filters: array} */
    public function listPublished(array $filters = []): array
    {
        $options = $this->validator->validatePublicListOptions($filters);
        $total = $this->materials->countPublished($options);

        return [
            'materials' => $this->materials->listPublished($options),
            'total' => $total,
            'page' => $options['page'],
            'page_size' => $options['page_size'],
            'pages' => max(1, (int) ceil($total / $options['page_size'])),
            'filters' => [
                'search' => $options['search'],
                'type' => $options['type'],
                'category_id' => $options['category_id'],
            ],
        ];
    }

    public function findForAdminById(int|string $materialId): ?array
    {
        $this->requireAdministratorId();

        return $this->materials->findForAdminById($materialId);
    }

    public function findForAdminBySlug(string $slug): ?array
    {
        $this->requireAdministratorId();

        return $this->materials->findForAdminBySlug($slug);
    }

    /** @return array{materials: array, total: int, page: int, page_size: int, pages: int, filters: array} */
    public function listForAdmin(array $filters = []): array
    {
        $this->requireAdministratorId();
        $options = $this->validator->validateAdminListOptions($filters);
        $total = $this->materials->countForAdmin($options);

        return [
            'materials' => $this->materials->listForAdmin($options),
            'total' => $total,
            'page' => $options['page'],
            'page_size' => $options['page_size'],
            'pages' => max(1, (int) ceil($total / $options['page_size'])),
            'filters' => [
                'search' => $options['search'],
                'type' => $options['type'],
                'category_id' => $options['category_id'],
                'status' => $options['status'],
            ],
        ];
    }

    private function createDraft(string $type, array $input): int|string
    {
        $createdBy = $this->requireAdministratorId();
        $validated = $this->validator->validate(array_replace($input, [
            'type' => $type,
            'status' => 'draft',
        ]));

        return $this->materials->create($createdBy, $validated);
    }

    private function requireAdministratorId(): int|string
    {
        $user = $this->auth->user();
        if ($user === null || ($user['role'] ?? null) !== 'administrator') {
            throw new DomainException('Administrator access is required.');
        }

        $normalizedId = UnsignedBigIntId::normalize($user['id'] ?? null);
        if ($normalizedId === null) {
            throw new UnexpectedValueException('Authenticated administrator ID is invalid.');
        }

        return UnsignedBigIntId::toPhpValue($normalizedId);
    }
}
