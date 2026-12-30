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
use Doctrine\DBAL\ParameterType;

final class CommentRepository
{
    private const TABLE = 'acx_comment';
    public const PENDING = 0;
    public const APPROVED = 1;
    public const SPAM = 2;

    private Connection $connection;

    public function __construct(Connection $connection)
    {
        $this->connection = $connection;
    }

    public function add(
        int $contentId,
        ?int $parentId,
        string $author,
        string $email,
        ?string $website,
        string $body,
        int $status = self::PENDING,
        ?string $akismetData = null
    ): int {
        $this->connection->insert(self::TABLE, [
            'content_id' => $contentId,
            'parent_id' => $parentId,
            'author' => $author,
            'email' => $email,
            'website' => $website,
            'body' => $body,
            'status' => $status,
            'created_at' => time(),
            'akismet_data' => $akismetData,
        ]);

        return (int) $this->connection->lastInsertId();
    }

    public function isApproved(int $id, int $contentId): bool
    {
        return (bool) $this->connection->fetchOne(
            'SELECT 1 FROM ' . self::TABLE . ' WHERE id = ? AND content_id = ? AND status = ?',
            [$id, $contentId, self::APPROVED]
        );
    }

    /**
     * Commentaires publiés, plus ceux en attente que le visiteur vient d'écrire.
     * L'e-mail n'est volontairement pas sélectionné.
     *
     * @param int[] $ownIds
     *
     * @return array<int, array<string, mixed>> arbre, réponses dans la clé "replies"
     */
    public function findThread(int $contentId, array $ownIds = []): array
    {
        $rows = $this->connection->createQueryBuilder()
            ->select('id', 'parent_id', 'author', 'website', 'body', 'status', 'created_at')
            ->from(self::TABLE)
            ->where('content_id = :contentId')
            ->andWhere('(status = :status OR id IN (:ownIds))')
            ->setParameter('contentId', $contentId, ParameterType::INTEGER)
            ->setParameter('status', self::APPROVED, ParameterType::INTEGER)
            ->setParameter('ownIds', $ownIds ?: [0], Connection::PARAM_INT_ARRAY)
            ->orderBy('created_at', 'ASC')
            ->addOrderBy('id', 'ASC')
            ->execute()
            ->fetchAllAssociative();

        $visible = array_flip(array_column($rows, 'id'));
        $byParent = [];
        foreach ($rows as $row) {
            $parentId = (int) $row['parent_id'];
            $byParent[isset($visible[$parentId]) ? $parentId : 0][] = $row;
        }

        return $this->buildTree($byParent, 0);
    }

    /** @return array<int, array<string, mixed>> */
    public function findByStatus(int $status, int $offset, int $limit): array
    {
        return $this->connection->createQueryBuilder()
            ->select('id', 'content_id', 'parent_id', 'author', 'email', 'website', 'body', 'created_at')
            ->from(self::TABLE)
            ->where('status = :status')
            ->setParameter('status', $status, ParameterType::INTEGER)
            ->orderBy('created_at', $status === self::PENDING ? 'ASC' : 'DESC')
            ->addOrderBy('id', 'ASC')
            ->setFirstResult($offset)
            ->setMaxResults($limit)
            ->execute()
            ->fetchAllAssociative();
    }

    public function countByStatus(int $status): int
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM ' . self::TABLE . ' WHERE status = ?', [$status]);
    }

    /** Données envoyées à Akismet, conservées seulement pour les indésirables. */
    public function getAkismetData(int $id): ?string
    {
        return $this->connection->fetchOne(
            'SELECT akismet_data FROM ' . self::TABLE . ' WHERE id = ? AND status = ?',
            [$id, self::SPAM]
        ) ?: null;
    }

    /** @return int[] */
    public function findContentIds(): array
    {
        return array_map('intval', $this->connection->fetchFirstColumn('SELECT DISTINCT content_id FROM ' . self::TABLE));
    }

    public function countByContent(int $contentId): int
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM ' . self::TABLE . ' WHERE content_id = ?', [$contentId]);
    }

    public function deleteByContent(int $contentId): void
    {
        $this->connection->delete(self::TABLE, ['content_id' => $contentId]);
    }

    public function countSpamBefore(int $timestamp): int
    {
        return (int) $this->connection->fetchOne(
            'SELECT COUNT(*) FROM ' . self::TABLE . ' WHERE status = ? AND created_at < ?',
            [self::SPAM, $timestamp]
        );
    }

    public function deleteSpamBefore(int $timestamp): void
    {
        $this->connection->executeStatement(
            'DELETE FROM ' . self::TABLE . ' WHERE status = ? AND created_at < ?',
            [self::SPAM, $timestamp]
        );
    }

    /** L'IP et le navigateur transmis à Akismet sont effacés. */
    public function approve(int $id): void
    {
        $this->connection->update(self::TABLE, ['status' => self::APPROVED, 'akismet_data' => null], ['id' => $id]);
    }

    /** Les réponses remontent d'un niveau au lieu de disparaître. */
    public function delete(int $id): void
    {
        $this->connection->transactional(static function (Connection $connection) use ($id): void {
            $parentId = $connection->fetchOne('SELECT parent_id FROM ' . self::TABLE . ' WHERE id = ?', [$id]);
            $connection->update(self::TABLE, ['parent_id' => $parentId ?: null], ['parent_id' => $id]);
            $connection->delete(self::TABLE, ['id' => $id]);
        });
    }

    private function buildTree(array $byParent, int $parentId): array
    {
        $tree = [];
        foreach ($byParent[$parentId] ?? [] as $row) {
            $row['replies'] = $this->buildTree($byParent, (int) $row['id']);
            $tree[] = $row;
        }

        return $tree;
    }
}
