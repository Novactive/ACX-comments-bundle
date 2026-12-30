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
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Contracts\Translation\TranslatorInterface;

final class NotifyCommand extends Command
{
    protected static $defaultName = 'acx:comments:notify';
    protected static $defaultDescription = 'Envoie aux modérateurs un récapitulatif des commentaires en attente';

    private CommentRepository $comments;
    private MailerInterface $mailer;
    private TranslatorInterface $translator;
    private array $config;

    public function __construct(
        CommentRepository $comments,
        MailerInterface $mailer,
        TranslatorInterface $translator,
        array $config
    ) {
        parent::__construct();
        $this->comments = $comments;
        $this->mailer = $mailer;
        $this->translator = $translator;
        $this->config = $config;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if (!$this->config['recipients']) {
            $output->writeln('Notifications désactivées : aucun destinataire configuré.');

            return Command::SUCCESS;
        }

        $count = $this->comments->countByStatus(CommentRepository::PENDING);
        if ($count === 0) {
            $output->writeln('Aucun commentaire en attente.');

            return Command::SUCCESS;
        }

        $email = (new Email())
            ->from($this->config['sender'])
            // Copie cachée : les modérateurs ne voient pas les adresses des autres.
            ->bcc(...$this->config['recipients'])
            ->subject($this->trans('mail.subject', $count))
            ->text(trim($this->trans('mail.body', $count) . "\n\n" . $this->config['moderation_url']));
        $this->mailer->send($email);

        $output->writeln(sprintf('Récapitulatif envoyé (%d en attente).', $count));

        return Command::SUCCESS;
    }

    private function trans(string $key, int $count): string
    {
        return $this->translator->trans($key, ['%count%' => $count], 'acx_comments', $this->config['locale']);
    }
}
