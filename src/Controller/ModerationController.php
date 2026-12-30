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

use ACX\CommentsBundle\Repository\CommentRepository;
use ACX\CommentsBundle\Spam\AkismetChecker;
use Ibexa\Core\MVC\Symfony\Security\Authorization\Attribute;
use Pagerfanta\Adapter\CallbackAdapter;
use Pagerfanta\Pagerfanta;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final class ModerationController extends AbstractController
{
    private const PER_PAGE = 25;
    private const TABS = [
        'pending' => CommentRepository::PENDING,
        'spam' => CommentRepository::SPAM,
        'approved' => CommentRepository::APPROVED,
    ];

    private CommentRepository $comments;
    private AkismetChecker $akismet;

    public function __construct(CommentRepository $comments, AkismetChecker $akismet)
    {
        $this->comments = $comments;
        $this->akismet = $akismet;
    }

    public function list(Request $request): Response
    {
        $this->denyAccessUnlessGranted(new Attribute('comments', 'moderate'));

        $tab = $this->getTab((string) $request->query->get('tab'));
        $status = self::TABS[$tab];

        $pager = new Pagerfanta(new CallbackAdapter(
            fn (): int => $this->comments->countByStatus($status),
            fn (int $offset, int $length): array => $this->comments->findByStatus($status, $offset, $length)
        ));
        $pager->setMaxPerPage(self::PER_PAGE);
        // Après avoir traité le dernier commentaire d'une page, revenir à la précédente.
        $pager->setNormalizeOutOfRangePages(true);
        $pager->setCurrentPage(max(1, (int) $request->query->get('page', '1')));

        return $this->render('@ACXComments/moderation.html.twig', [
            'tab' => $tab,
            'counts' => array_map([$this->comments, 'countByStatus'], self::TABS),
            'pager' => $pager,
        ]);
    }

    public function update(Request $request, int $id, string $action): Response
    {
        $this->denyAccessUnlessGranted(new Attribute('comments', 'moderate'));

        if (!$this->isCsrfTokenValid('moderate_comment', (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        if ($action === 'approve') {
            $akismetData = $this->comments->getAkismetData($id);
            $this->comments->approve($id);
            if ($akismetData !== null) {
                $this->akismet->submitHam((array) json_decode($akismetData, true));
            }
        } else {
            $this->comments->delete($id);
        }

        return $this->redirectToRoute('acx_comments.moderation', [
            'tab' => $this->getTab((string) $request->request->get('tab')),
            'page' => max(1, (int) $request->request->get('page', '1')),
        ]);
    }

    private function getTab(string $tab): string
    {
        return isset(self::TABS[$tab]) ? $tab : 'pending';
    }
}
