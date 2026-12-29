<?php

namespace App\EventListener;

use EasyCorp\Bundle\EasyAdminBundle\Contracts\Provider\AdminContextProviderInterface;
use EasyCorp\Bundle\EasyAdminBundle\Event\AfterEntityDeletedEvent;
use EasyCorp\Bundle\EasyAdminBundle\Event\AfterEntityPersistedEvent;
use EasyCorp\Bundle\EasyAdminBundle\Event\AfterEntityUpdatedEvent;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

final class CrudFlashListener
{
    public function __construct(
        private readonly RequestStack $requestStack,
        private readonly AdminContextProviderInterface $adminContext,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[AsEventListener(event: AfterEntityPersistedEvent::class)]
    public function onPersisted(): void
    {
        $this->addSuccess('%entity% created.', ['%entity%' => $this->entityLabel()]);
    }

    #[AsEventListener(event: AfterEntityUpdatedEvent::class)]
    public function onUpdated(): void
    {
        $request = $this->requestStack->getCurrentRequest();
        if (null === $request || $request->isXmlHttpRequest()) {
            return;
        }

        $this->addSuccess('%entity% updated.', ['%entity%' => $this->entityLabel()]);
    }

    #[AsEventListener(event: AfterEntityDeletedEvent::class)]
    public function onDeleted(): void
    {
        $request = $this->requestStack->getCurrentRequest();
        $session = $request?->hasSession() ? $request->getSession() : null;
        if (!$session instanceof FlashBagAwareSessionInterface) {
            return;
        }

        $count = $request->attributes->getInt('_crud_deleted_count') + 1;
        $request->attributes->set('_crud_deleted_count', $count);

        $message = 1 === $count
            ? $this->translate('%entity% deleted.', ['%entity%' => $this->entityLabel()])
            : $this->translate('%count% %entity% deleted.', [
                '%count%' => $count,
                '%entity%' => $this->entityLabel(true),
            ]);

        $session->getFlashBag()->set('success', $message);
    }

    /** @param array<string, string|int> $parameters */
    private function addSuccess(string $message, array $parameters): void
    {
        $request = $this->requestStack->getCurrentRequest();
        $session = $request?->hasSession() ? $request->getSession() : null;
        if (!$session instanceof FlashBagAwareSessionInterface) {
            return;
        }

        $session->getFlashBag()->add('success', $this->translate($message, $parameters));
    }

    /** @param array<string, string|int> $parameters */
    private function translate(string $message, array $parameters): string
    {
        return $this->translator->trans($message, $parameters, $this->translationDomain());
    }

    private function entityLabel(bool $plural = false): string
    {
        $context = $this->adminContext->getContext();
        $crud = $context?->getCrud();
        $label = $plural ? $crud?->getEntityLabelInPlural() : $crud?->getEntityLabelInSingular();
        if ($label instanceof TranslatableInterface) {
            return $label->trans($this->translator);
        }

        if (\is_string($label) && '' !== $label) {
            return $this->translator->trans($label, domain: $this->translationDomain());
        }

        return $this->translator->trans($plural ? 'Items' : 'Item', domain: $this->translationDomain());
    }

    private function translationDomain(): string
    {
        return $this->adminContext->getContext()?->getI18n()->getTranslationDomain() ?? 'messages';
    }
}
