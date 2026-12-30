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

namespace ACX\CommentsBundle\Controller;

use ACX\CommentsBundle\Repository\BlockedWords;
use ACX\CommentsBundle\Repository\ContentTypeSettings;
use Ibexa\Contracts\Core\Repository\ContentTypeService;
use Ibexa\Core\MVC\Symfony\Security\Authorization\Attribute;
use Ibexa\Core\MVC\Symfony\SiteAccess\SiteAccessServiceInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Translation\TranslatorInterface;

final class SettingsController extends AbstractController
{
    private ContentTypeService $contentTypeService;
    private ContentTypeSettings $settings;
    private BlockedWords $blockedWords;
    private SiteAccessServiceInterface $siteAccessService;
    private TranslatorInterface $translator;

    public function __construct(
        ContentTypeService $contentTypeService,
        ContentTypeSettings $settings,
        BlockedWords $blockedWords,
        SiteAccessServiceInterface $siteAccessService,
        TranslatorInterface $translator
    ) {
        $this->contentTypeService = $contentTypeService;
        $this->settings = $settings;
        $this->blockedWords = $blockedWords;
        $this->siteAccessService = $siteAccessService;
        $this->translator = $translator;
    }

    public function edit(Request $request): Response
    {
        $this->denyAccessUnlessGranted(new Attribute('comments', 'configure'));

        $siteAccesses = $this->getFrontSiteAccesses();
        $siteAccess = (string) $request->query->get('site_access', ContentTypeSettings::ALL);
        if ($siteAccess !== ContentTypeSettings::ALL && !in_array($siteAccess, $siteAccesses, true)) {
            throw $this->createNotFoundException('SiteAccess inconnu.');
        }

        $groups = [];
        $ids = [];
        foreach ($this->contentTypeService->loadContentTypeGroups() as $group) {
            $rows = [];
            foreach ($this->contentTypeService->loadContentTypes($group) as $contentType) {
                // Un type peut appartenir à plusieurs groupes : ne l'afficher qu'une fois.
                if (isset($ids[$contentType->id])) {
                    continue;
                }
                $ids[$contentType->id] = true;
                $rows[] = [
                    'id' => $contentType->id,
                    'name' => $contentType->getName() ?: $contentType->identifier,
                    'identifier' => $contentType->identifier,
                    'enabled' => $this->settings->isEnabled($contentType, $siteAccess),
                ];
            }
            if ($rows) {
                $groups[] = ['name' => $group->identifier, 'content_types' => $rows];
            }
        }

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('comment_settings', (string) $request->request->get('_token'))) {
                throw $this->createAccessDeniedException('Jeton CSRF invalide.');
            }

            if ($request->request->has('reset') && $siteAccess !== ContentTypeSettings::ALL) {
                $this->settings->reset($siteAccess);

                return $this->redirectAfterSave($siteAccess);
            }

            $checked = array_map('intval', $request->request->all('enabled'));
            $settings = [];
            foreach (array_keys($ids) as $id) {
                $settings[$id] = in_array($id, $checked, true);
            }
            $this->settings->save($settings, $siteAccess);

            return $this->redirectAfterSave($siteAccess);
        }

        return $this->render('@ACXComments/settings.html.twig', [
            'groups' => $groups,
            'site_access' => $siteAccess,
            'site_accesses' => $siteAccesses,
            'blocked_words' => $this->blockedWords->getWords(),
            'blocked_words_action' => $this->blockedWords->getAction(),
            'blocked_words_actions' => BlockedWords::ACTIONS,
            'has_own_settings' => $siteAccess !== ContentTypeSettings::ALL && $this->settings->hasOwnSettings($siteAccess),
        ]);
    }

    public function blockedWords(Request $request): Response
    {
        $this->denyAccessUnlessGranted(new Attribute('comments', 'configure'));

        if (!$this->isCsrfTokenValid('comment_settings', (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $lines = array_map('trim', preg_split('/\R/', (string) $request->request->get('words')) ?: []);
        $words = implode("\n", array_unique(array_filter($lines, static fn (string $line): bool => $line !== '')));
        $action = (string) $request->request->get('action');

        if (strlen($words) > BlockedWords::MAX_BYTES || !in_array($action, BlockedWords::ACTIONS, true)) {
            $this->addFlash('error', $this->translator->trans('blocked_words.invalid', [], 'acx_comments'));

            return $this->redirectToRoute('acx_comments.settings');
        }

        $this->blockedWords->save($words, $action);

        return $this->redirectAfterSave(ContentTypeSettings::ALL);
    }

    private function redirectAfterSave(string $siteAccess): Response
    {
        $this->addFlash('success', $this->translator->trans('settings.saved', [], 'acx_comments'));

        return $this->redirectToRoute(
            'acx_comments.settings',
            $siteAccess === ContentTypeSettings::ALL ? [] : ['site_access' => $siteAccess]
        );
    }

    /** @return string[] SiteAccess du site public, sans ceux du back-office */
    private function getFrontSiteAccesses(): array
    {
        $names = [];
        foreach ($this->siteAccessService->getAll() as $siteAccess) {
            foreach ($siteAccess->groups as $group) {
                if ($group->getName() === 'admin_group') {
                    continue 2;
                }
            }
            $names[] = $siteAccess->name;
        }
        sort($names);

        return $names;
    }
}
