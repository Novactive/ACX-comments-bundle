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

use ACX\CommentsBundle\Form\CommentType;
use ACX\CommentsBundle\Repository\BlockedWords;
use ACX\CommentsBundle\Repository\CommentRepository;
use ACX\CommentsBundle\Repository\ContentTypeSettings;
use ACX\CommentsBundle\Spam\AkismetChecker;
use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\Exceptions\NotFoundException;
use Ibexa\Contracts\Core\Repository\Exceptions\UnauthorizedException;
use Ibexa\Core\MVC\Symfony\SiteAccess\SiteAccessServiceInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Contracts\Translation\TranslatorInterface;

final class CommentController extends AbstractController
{
    private const SESSION_KEY = 'acx_comments.own_ids';

    private ContentService $contentService;
    private CommentRepository $comments;
    private RateLimiterFactory $limiter;
    private AkismetChecker $akismet;
    private BlockedWords $blockedWords;
    private ContentTypeSettings $settings;
    private SiteAccessServiceInterface $siteAccessService;
    private TranslatorInterface $translator;

    public function __construct(
        ContentService $contentService,
        CommentRepository $comments,
        RateLimiterFactory $limiter,
        AkismetChecker $akismet,
        BlockedWords $blockedWords,
        ContentTypeSettings $settings,
        SiteAccessServiceInterface $siteAccessService,
        TranslatorInterface $translator
    ) {
        $this->contentService = $contentService;
        $this->comments = $comments;
        $this->limiter = $limiter;
        $this->akismet = $akismet;
        $this->blockedWords = $blockedWords;
        $this->settings = $settings;
        $this->siteAccessService = $siteAccessService;
        $this->translator = $translator;
    }

    public function thread(Request $request, int $contentId): Response
    {
        if (!$this->isCommentable($contentId)) {
            if ($request->isMethod('POST')) {
                throw $this->createNotFoundException();
            }

            // Réponse vide : le script retire le bloc de la page.
            $response = new Response('', Response::HTTP_NO_CONTENT);
            $response->setPrivate();
            $response->headers->addCacheControlDirective('no-store');

            return $response;
        }

        $form = $this->createForm(CommentType::class);
        $form->handleRequest($request);
        $submitted = false;
        // Permet au visiteur de voir ses propres commentaires en attente.
        $ownIds = $request->getSession()->get(self::SESSION_KEY, []);
        $status = Response::HTTP_OK;

        if ($form->isSubmitted()) {
            $status = Response::HTTP_UNPROCESSABLE_ENTITY;

            if ($form->isValid()) {
                $data = $form->getData();
                $isBlocked = $this->blockedWords->matches($data['body']);
                if ($isBlocked && $this->blockedWords->getAction() === BlockedWords::REJECT) {
                    $form->get('body')->addError(new FormError($this->translator->trans('form.blocked_word', [], 'acx_comments')));
                } elseif (!$this->limiter->create((string) $request->getClientIp())->consume()->isAccepted()) {
                    $form->addError(new FormError($this->translator->trans('form.too_many', [], 'acx_comments')));
                    $status = Response::HTTP_TOO_MANY_REQUESTS;
                } else {
                    // Un robot piégé reçoit la même réponse qu'un humain.
                    if (empty($data['subject_check'])) {
                        $parentId = (int) $data['parent'];
                        $description = $this->akismet->describe(
                            $request,
                            $data['author'],
                            $data['email'],
                            $data['website'],
                            $data['body']
                        );
                        // Déjà classé par la liste de mots : inutile de le transmettre à Akismet.
                        $isSpam = !$isBlocked && $this->akismet->isSpam($description);
                        $ownIds[] = $this->comments->add(
                            $contentId,
                            $this->comments->isApproved($parentId, $contentId) ? $parentId : null,
                            $data['author'],
                            $data['email'],
                            $data['website'],
                            $data['body'],
                            $isBlocked || $isSpam ? CommentRepository::SPAM : CommentRepository::PENDING,
                            // Nécessaire pour signaler ensuite un faux positif à Akismet.
                            $isSpam ? (string) json_encode($description, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) : null
                        );
                        $request->getSession()->set(self::SESSION_KEY, array_slice($ownIds, -50));
                    }
                    $form = $this->createForm(CommentType::class);
                    $submitted = true;
                    $status = Response::HTTP_OK;
                }
            }
        }

        $response = $this->render('@ACXComments/thread.html.twig', [
            'comments' => $this->comments->findThread($contentId, $ownIds),
            'form' => $form->createView(),
            'submitted' => $submitted,
        ], new Response('', $status));

        // Le jeton CSRF est propre à la session : ne jamais mettre en cache.
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }

    private function isCommentable(int $contentId): bool
    {
        try {
            // Vérifie aussi que l'internaute a le droit de lire le contenu.
            $info = $this->contentService->loadContentInfo($contentId);
        } catch (NotFoundException | UnauthorizedException $e) {
            throw $this->createNotFoundException('', $e);
        }

        $siteAccess = $this->siteAccessService->getCurrent();

        return $info->isPublished()
            && !$info->isHidden
            && $this->settings->isEnabled($info->getContentType(), $siteAccess ? $siteAccess->name : ContentTypeSettings::ALL);
    }
}
