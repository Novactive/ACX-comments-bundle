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

namespace ACX\CommentsBundle\Command;

use ACX\CommentsBundle\Repository\CommentRepository;
use Ibexa\Contracts\Core\Repository\Exceptions\NotFoundException;
use Ibexa\Contracts\Core\Repository\Repository;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

final class PurgeCommand extends Command
{
    protected static $defaultName = 'acx:comments:purge';
    protected static $defaultDescription = 'Supprime les commentaires des contenus supprimés et les anciens indésirables';

    private CommentRepository $comments;
    private Repository $repository;
    private int $spamRetentionDays;

    public function __construct(CommentRepository $comments, Repository $repository, int $spamRetentionDays)
    {
        parent::__construct();
        $this->comments = $comments;
        $this->repository = $repository;
        $this->spamRetentionDays = $spamRetentionDays;
    }

    protected function configure(): void
    {
        $this->addOption('dry-run', null, InputOption::VALUE_NONE, 'Compte sans rien supprimer');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $dryRun = (bool) $input->getOption('dry-run');

        $orphans = 0;
        foreach ($this->comments->findContentIds() as $contentId) {
            if ($this->contentExists($contentId)) {
                continue;
            }
            $orphans += $this->comments->countByContent($contentId);
            if (!$dryRun) {
                $this->comments->deleteByContent($contentId);
            }
        }

        $limit = time() - $this->spamRetentionDays * 86400;
        $spam = $this->comments->countSpamBefore($limit);
        if (!$dryRun) {
            $this->comments->deleteSpamBefore($limit);
        }

        $io->success(sprintf(
            '%s : %d commentaire(s) de contenus supprimés, %d indésirable(s) de plus de %d jours.',
            $dryRun ? 'À supprimer' : 'Supprimés',
            $orphans,
            $spam,
            $this->spamRetentionDays
        ));

        return Command::SUCCESS;
    }

    /** Un contenu à la corbeille existe encore : ses commentaires sont conservés. */
    private function contentExists(int $contentId): bool
    {
        try {
            $this->repository->sudo(
                static fn (Repository $repository) => $repository->getContentService()->loadContentInfo($contentId)
            );

            return true;
        } catch (NotFoundException $e) {
            return false;
        }
    }
}
