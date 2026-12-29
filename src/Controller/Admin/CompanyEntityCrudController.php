<?php

namespace App\Controller\Admin;

use App\Entity\CompanyEntity;
use App\Form\CompanyNpwpSearchType;
use App\Service\ProfileCrud;
use App\Service\ProfileFormFactory;
use App\Service\ProfileValues;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\KeyValueStore;
use EasyCorp\Bundle\EasyAdminBundle\Context\AdminContext;
use EasyCorp\Bundle\EasyAdminBundle\Dto\EntityDto;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGeneratorInterface;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** @extends UserReferenceCrudController<CompanyEntity> */
#[IsGranted('ROLE_SUPERADMIN')]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
final class CompanyEntityCrudController extends UserReferenceCrudController
{
    protected const string LABEL = 'Company Entity';
    protected const string PLURAL = 'Company Entities';

    public function __construct(
        private readonly ProfileFormFactory $profileFormFactory,
        private readonly ProfileCrud $profileCrudService,
        private readonly ProfileValues $profileValues,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return CompanyEntity::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return parent::configureCrud($crud)->setSearchFields(['code', 'name'])
            ->addFormTheme('form/profile_theme.html.twig')
            ->overrideTemplate('crud/index', 'admin/company_entity_index.html.twig');
    }

    public function configureResponseParameters(KeyValueStore $responseParameters): KeyValueStore
    {
        if ('index' === $responseParameters->get('pageName') && $this->npwpSearchable()) {
            $responseParameters->set('npwp_search_form', $this->createForm(CompanyNpwpSearchType::class)->createView());
        }

        return $responseParameters;
    }

    #[AdminRoute('/npwp-search', name: 'npwp_search', options: ['methods' => ['POST']])]
    public function npwpSearch(Request $request, AdminUrlGeneratorInterface $adminUrl): Response
    {
        if (!$this->npwpSearchable()) {
            throw $this->createAccessDeniedException();
        }

        $form = $this->createForm(CompanyNpwpSearchType::class)->handleRequest($request);
        if (!$form->isSubmitted() || !$form->isValid()) {
            $this->addFlash('danger', 'Enter an NPWP.');

            return $this->redirect($adminUrl->unsetAll()->setController(self::class)->setAction('index')->generateUrl());
        }

        $query = $form->get('npwp')->getData();
        try {
            $number = CompanyEntity::normalizeNpwp(is_string($query) ? $query : null);
        } catch (\InvalidArgumentException) {
            $this->addFlash('danger', 'Invalid NPWP.');

            return $this->redirect($adminUrl->unsetAll()->setController(self::class)->setAction('index')->generateUrl());
        }
        if (null === $number) {
            $this->addFlash('danger', 'Enter an NPWP.');

            return $this->redirect($adminUrl->unsetAll()->setController(self::class)->setAction('index')->generateUrl());
        }

        $company = $this->profileCrudService->findNpwp($number);
        if (!$company instanceof CompanyEntity || null === $company->id) {
            $this->addFlash('warning', 'No matching entity.');

            return $this->redirect($adminUrl->unsetAll()->setController(self::class)->setAction('index')->generateUrl());
        }

        return $this->redirect($adminUrl->unsetAll()->setController(self::class)->setAction('edit')->setEntityId($company->id)->generateUrl());
    }

    /**
     * @param EntityDto<CompanyEntity> $entityDto
     * @param AdminContext<CompanyEntity> $context
     */
    public function createNewFormBuilder(EntityDto $entityDto, KeyValueStore $formOptions, AdminContext $context): FormBuilderInterface
    {
        $builder = parent::createNewFormBuilder($entityDto, $formOptions, $context);
        $record = $context->getEntity()->getInstance();
        if ($record instanceof CompanyEntity) {
            $this->profileFormFactory->attach($builder, $record, $context->getRequest()->getLocale());
        }

        return $builder;
    }

    /**
     * @param EntityDto<CompanyEntity> $entityDto
     * @param AdminContext<CompanyEntity> $context
     */
    public function createEditFormBuilder(EntityDto $entityDto, KeyValueStore $formOptions, AdminContext $context): FormBuilderInterface
    {
        $builder = parent::createEditFormBuilder($entityDto, $formOptions, $context);
        $record = $context->getEntity()->getInstance();
        if ($record instanceof CompanyEntity) {
            $this->profileFormFactory->attach($builder, $record, $context->getRequest()->getLocale());
        }

        return $builder;
    }

    public function persistEntity(EntityManagerInterface $entityManager, object $entityInstance): void
    {
        $this->profileCrudService->persist($entityManager, $entityInstance);
    }

    public function updateEntity(EntityManagerInterface $entityManager, object $entityInstance): void
    {
        $this->profileCrudService->update($entityManager, $entityInstance);
    }

    private function npwpSearchable(): bool
    {
        try {
            $fields = $this->profileValues->definitions(new CompanyEntity());
        } catch (AccessDeniedException) {
            return false;
        }

        return isset($fields['company.npwp']);
    }
}
