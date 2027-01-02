<?php

namespace App\EventListener;

use App\Service\ApplicationSettings;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Twig\Environment;
use Twig\Extension\CoreExtension;

#[AsEventListener(priority: 20)]
final class LocaleListener
{
    public function __construct(private ApplicationSettings $settings, private Environment $twig)
    {
    }

    public function __invoke(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest()) {
            return;
        }

        $settings = $this->settings->values();
        $this->twig->addGlobal('application_settings', $settings);

        if (!$request->hasSession()) {
            return;
        }
        $locale = $request->query->getString('_locale');
        if (isset(ApplicationSettings::LANGUAGES[$locale])) {
            $request->getSession()->set('_locale', $locale);
        } else {
            $saved = $request->hasPreviousSession() ? $request->getSession()->get('_locale') : null;
            $locale = is_string($saved) && isset(ApplicationSettings::LANGUAGES[$saved]) ? $saved : $settings['default_language'];
        }
        $request->setLocale($locale);

        $twig = $this->twig->getExtension(CoreExtension::class);
        $twig->setTimezone($settings['timezone']);
        $twig->setDateFormat(ApplicationSettings::DATES[$settings['date_format']]);
        $twig->setNumberFormat(2, ...ApplicationSettings::NUMBERS[$settings['number_format']]);
    }
}
