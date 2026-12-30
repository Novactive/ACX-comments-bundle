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

namespace ACX\CommentsBundle\Spam;

use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/** Désactivé tant qu'aucune clé API n'est configurée. */
final class AkismetChecker
{
    private const ENDPOINT = 'https://rest.akismet.com/1.1/';

    private HttpClientInterface $httpClient;
    private LoggerInterface $logger;
    private ?string $apiKey;
    private bool $testMode;

    public function __construct(
        HttpClientInterface $httpClient,
        LoggerInterface $logger,
        ?string $apiKey,
        bool $testMode
    ) {
        $this->httpClient = $httpClient;
        $this->logger = $logger;
        $this->apiKey = $apiKey;
        $this->testMode = $testMode;
    }

    /** @return array<string, string> description du commentaire au format Akismet */
    public function describe(Request $request, string $author, string $email, ?string $website, string $body): array
    {
        return [
            'blog' => $request->getSchemeAndHttpHost(),
            'user_ip' => (string) $request->getClientIp(),
            'user_agent' => substr((string) $request->headers->get('User-Agent'), 0, 1000),
            // Requête AJAX : le referer est la page de l'article.
            'permalink' => substr((string) $request->headers->get('Referer'), 0, 2000),
            'comment_type' => 'comment',
            'comment_author' => $author,
            'comment_author_email' => $email,
            'comment_author_url' => (string) $website,
            'comment_content' => $body,
            'blog_lang' => $request->getLocale(),
            'blog_charset' => 'UTF-8',
        ];
    }

    /**
     * En cas de panne ou de clé invalide, renvoie false : le commentaire suit
     * alors la modération normale au lieu d'être perdu.
     *
     * @param array<string, string> $comment
     */
    public function isSpam(array $comment): bool
    {
        $verdict = $this->call('comment-check', $comment);
        if ($verdict !== null && $verdict !== 'true' && $verdict !== 'false') {
            $this->logger->error('Réponse Akismet inattendue', ['response' => $verdict]);
        }

        return $verdict === 'true';
    }

    /**
     * Signale un commentaire classé indésirable à tort. Un échec n'empêche pas sa publication.
     *
     * @param array<string, string> $comment
     */
    public function submitHam(array $comment): void
    {
        $this->call('submit-ham', $comment);
    }

    private function call(string $method, array $comment): ?string
    {
        if ($this->apiKey === null || $this->apiKey === '') {
            return null;
        }

        $parameters = ['api_key' => $this->apiKey] + $comment;
        if ($this->testMode) {
            $parameters['is_test'] = '1';
        }

        try {
            return trim($this->httpClient->request('POST', self::ENDPOINT . $method, [
                'body' => $parameters,
                'timeout' => 3,
                'max_duration' => 5,
            ])->getContent());
        } catch (ExceptionInterface $e) {
            $this->logger->error('Akismet injoignable', ['exception' => $e]);

            return null;
        }
    }
}
