<?php

/**
 * ACXCommentsBundle.
 *
 * @package   ACX\CommentsBundle
 *
 * @author    AlmaviaCX <dirtech.web@almaviacx.com>
 * @copyright 2026 Novactive
 * @license   https://github.com/Novactive/ACX-comments-bundle/blob/main/LICENSE MIT Licence
 */

declare(strict_types=1);

namespace ACX\CommentsBundle\EventListener;

use Ibexa\AdminUi\Menu\Event\ConfigureMenuEvent;
use Ibexa\AdminUi\Menu\MainMenuBuilder;
use Ibexa\Core\MVC\Symfony\Security\Authorization\Attribute;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

final class MenuListener implements EventSubscriberInterface
{
    private AuthorizationCheckerInterface $authorizationChecker;

    public function __construct(AuthorizationCheckerInterface $authorizationChecker)
    {
        $this->authorizationChecker = $authorizationChecker;
    }

    public static function getSubscribedEvents(): array
    {
        return [ConfigureMenuEvent::MAIN_MENU => 'onMainMenu'];
    }

    public function onMainMenu(ConfigureMenuEvent $event): void
    {
        $content = $event->getMenu()->getChild(MainMenuBuilder::ITEM_CONTENT);
        if ($content !== null && $this->authorizationChecker->isGranted(new Attribute('comments', 'moderate'))) {
            $content->addChild('main__content__comments', [
                'label' => 'menu.moderation',
                'route' => 'acx_comments.moderation',
                'extras' => ['translation_domain' => 'acx_comments'],
            ]);
        }

        $admin = $event->getMenu()->getChild(MainMenuBuilder::ITEM_ADMIN);
        if ($admin !== null && $this->authorizationChecker->isGranted(new Attribute('comments', 'configure'))) {
            $admin->addChild('main__admin__comments', [
                'label' => 'menu.settings',
                'route' => 'acx_comments.settings',
                'extras' => ['translation_domain' => 'acx_comments'],
            ]);
        }
    }
}
