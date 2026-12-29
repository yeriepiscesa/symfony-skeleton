<?php

namespace App\Controller;

use App\Entity\CompanyEntity;
use App\Entity\User;
use App\Service\ProfileRecords;
use App\Service\ProfileValues;
use ProfileBuilder\RegionCatalog;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Routing\Attribute\Route;

#[IsGranted('ROLE_USER')]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
final class ProfileRegionController extends AbstractController
{
    public function __construct(
        private readonly ProfileRecords $records,
        private readonly ProfileValues $values,
        private readonly RegionCatalog $regions,
    ) {
    }

    #[Route(
        '/profiles/{target}/new/fields/{field}/regions',
        name: 'profile_regions_new',
        requirements: [
            'target' => 'user|company_entity',
            'field' => '[a-z][a-z0-9_]{0,63}\.[a-z][a-z0-9_]{0,63}',
        ],
        methods: ['GET'],
    )]
    public function unsaved(string $target, string $field, Request $request): JsonResponse
    {
        if (!$this->isGranted('ROLE_SUPERADMIN')) {
            throw $this->createAccessDeniedException();
        }
        $record = 'user' === $target ? new User() : new CompanyEntity();

        return $this->search($record, $field, $request);
    }

    #[Route(
        '/profiles/{target}/{id}/fields/{field}/regions',
        name: 'profile_regions',
        requirements: [
            'target' => 'user|company_entity',
            'id' => '[1-9][0-9]*',
            'field' => '[a-z][a-z0-9_]{0,63}\.[a-z][a-z0-9_]{0,63}',
        ],
        methods: ['GET'],
    )]
    public function __invoke(string $target, int $id, string $field, Request $request): JsonResponse
    {
        $record = $this->records->find($target, $id) ?? throw new NotFoundHttpException();

        return $this->search($record, $field, $request);
    }

    private function search(User|CompanyEntity $record, string $field, Request $request): JsonResponse
    {
        try {
            $definition = $this->values->definitions($record)[$field] ?? null;
            if (null === $definition || 'region' !== $definition->type) {
                throw new AccessDeniedException();
            }
            if (null !== $record->id) {
                $this->values->get($record, $field);
            }
        } catch (AccessDeniedException) {
            throw $this->createAccessDeniedException();
        }

        $locale = $request->getLocale();
        $country = $request->query->getString('country');
        $query = mb_substr($request->query->getString('q'), 0, 80);
        $state = $request->query->get('state');
        $stateId = is_string($state) && preg_match('/^[1-9][0-9]*$/D', $state) ? (int) $state : null;

        $items = [];
        if ('' === $country) {
            foreach ($this->regions->countries($locale) as $code => $label) {
                $items[] = ['value' => $code, 'label' => $label];
            }
        } elseif (!preg_match('/^[A-Z]{2}$/D', $country)) {
            throw new NotFoundHttpException();
        } elseif (!$request->query->has('state') && '' === $query) {
            foreach ($this->regions->states($country, $locale) as $stateKey => $label) {
                $items[] = ['value' => $stateKey, 'label' => $label];
            }
        } else {
            foreach ($this->regions->cities($country, $stateId, $query, $locale) as $cityId => $label) {
                $items[] = ['value' => $cityId, 'label' => $label];
            }
        }

        return $this->json(['items' => $items]);
    }
}
