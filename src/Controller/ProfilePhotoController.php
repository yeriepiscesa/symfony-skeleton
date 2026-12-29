<?php

namespace App\Controller;

use App\Service\ProfilePhotos;
use App\Service\ProfileRecords;
use App\Service\ProfileValues;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Routing\Attribute\Route;

#[IsGranted('ROLE_USER')]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
final class ProfilePhotoController extends AbstractController
{
    public function __construct(
        private readonly ProfileRecords $records,
        private readonly ProfileValues $values,
        private readonly ProfilePhotos $photos,
    ) {
    }

    #[Route(
        '/profiles/{target}/{id}/fields/{field}/photo',
        name: 'profile_photo',
        requirements: [
            'target' => 'user|company_entity',
            'id' => '[1-9][0-9]*',
            'field' => '[a-z][a-z0-9_]{0,63}\.[a-z][a-z0-9_]{0,63}',
        ],
        methods: ['GET'],
    )]
    public function __invoke(string $target, int $id, string $field): Response
    {
        $record = $this->records->find($target, $id) ?? throw new NotFoundHttpException();
        try {
            $definition = $this->values->definitions($record)[$field] ?? null;
            if (null === $definition || 'image' !== $definition->type) {
                throw new AccessDeniedException();
            }
            $photo = $this->values->get($record, $field);
        } catch (AccessDeniedException) {
            throw $this->createAccessDeniedException();
        }
        if (!is_string($photo)) {
            throw new NotFoundHttpException();
        }
        $response = $this->photos->respond($photo) ?? throw new NotFoundHttpException();
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        return $response;
    }
}
