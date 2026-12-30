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

namespace ACX\CommentsBundle\Repository;

use Doctrine\DBAL\Connection;

/** Mots interdits dans les messages, communs à tous les SiteAccess. */
final class BlockedWords
{
    public const REJECT = 'reject';
    public const SPAM = 'spam';
    public const ACTIONS = [self::REJECT, self::SPAM];

    /** Limite d'une colonne TEXT sous MySQL, en octets. */
    public const MAX_BYTES = 65535;

    private const TABLE = 'acx_comment_option';
    private const WORDS = 'blocked_words';
    private const ACTION = 'blocked_words_action';

    private Connection $connection;

    public function __construct(Connection $connection)
    {
        $this->connection = $connection;
    }

    /** Un mot ou une expression par ligne. */
    public function getWords(): string
    {
        return $this->get(self::WORDS) ?? '';
    }

    public function getAction(): string
    {
        $action = $this->get(self::ACTION);

        return in_array($action, self::ACTIONS, true) ? $action : self::REJECT;
    }

    public function save(string $words, string $action): void
    {
        $this->connection->transactional(function (Connection $connection) use ($words, $action): void {
            foreach ([self::WORDS => $words, self::ACTION => $action] as $name => $value) {
                $connection->delete(self::TABLE, ['name' => $name]);
                $connection->insert(self::TABLE, ['name' => $name, 'value' => $value]);
            }
        });
    }

    /** Mots entiers, sans tenir compte de la casse ni des accents. "mot*" couvre aussi les mots qui commencent ainsi. */
    public function matches(string $message): bool
    {
        $patterns = [];
        foreach (explode("\n", $this->normalize($this->getWords())) as $word) {
            $word = trim($word);
            $prefix = substr($word, -1) === '*';
            $word = trim(rtrim($word, '*'));
            if ($word !== '') {
                $pattern = (string) preg_replace('/\s+/u', '\s+', preg_quote($word, '/'));
                $patterns[] = $pattern . ($prefix ? '' : '(?![\p{L}\p{N}])');
            }
        }

        $message = $this->normalize($message);
        // Par lots, pour ne pas dépasser la taille maximale d'une expression régulière.
        foreach (array_chunk($patterns, 200) as $chunk) {
            if (preg_match('/(?<![\p{L}\p{N}])(?:' . implode('|', $chunk) . ')/u', $message) === 1) {
                return true;
            }
        }

        return false;
    }

    private function normalize(string $text): string
    {
        $text = \Normalizer::normalize($text, \Normalizer::FORM_KD) ?: $text;
        // Retire les accents et les caractères invisibles.
        $text = (string) preg_replace('/[\p{Mn}\p{Cf}]+/u', '', $text);

        return strtr(mb_strtolower($text, 'UTF-8'), ['œ' => 'oe', 'æ' => 'ae', '’' => "'"]);
    }

    private function get(string $name): ?string
    {
        $value = $this->connection->fetchOne('SELECT value FROM ' . self::TABLE . ' WHERE name = ?', [$name]);

        return $value === false ? null : (string) $value;
    }
}
