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
use Ibexa\Contracts\Core\Repository\Values\ContentType\ContentType;

/**
 * Types de contenu ouverts aux commentaires. Par ordre de priorité :
 * réglage du SiteAccess, réglage commun, configuration "content_types".
 */
final class ContentTypeSettings
{
    private const TABLE = 'acx_comment_setting';
    /** Réglage commun à tous les SiteAccess. */
    public const ALL = '';

    private Connection $connection;
    /** @var string[] */
    private array $defaultContentTypes;

    public function __construct(Connection $connection, array $defaultContentTypes)
    {
        $this->connection = $connection;
        $this->defaultContentTypes = $defaultContentTypes;
    }

    public function isEnabled(ContentType $contentType, string $siteAccess): bool
    {
        // Le réglage commun ('') est trié après celui du SiteAccess.
        $enabled = $this->connection->fetchOne(
            'SELECT enabled FROM ' . self::TABLE . ' WHERE content_type_id = ? AND site_access IN (?, ?) ORDER BY site_access DESC',
            [$contentType->id, $siteAccess, self::ALL]
        );

        return $enabled === false
            ? in_array($contentType->identifier, $this->defaultContentTypes, true)
            : (bool) $enabled;
    }

    public function hasOwnSettings(string $siteAccess): bool
    {
        return (bool) $this->connection->fetchOne('SELECT COUNT(*) FROM ' . self::TABLE . ' WHERE site_access = ?', [$siteAccess]);
    }

    /** @param array<int, bool> $settings identifiant numérique du type => activé */
    public function save(array $settings, string $siteAccess): void
    {
        $this->connection->transactional(function (Connection $connection) use ($settings, $siteAccess): void {
            $this->reset($siteAccess);
            foreach ($settings as $contentTypeId => $enabled) {
                $connection->insert(self::TABLE, [
                    'site_access' => $siteAccess,
                    'content_type_id' => $contentTypeId,
                    'enabled' => (int) $enabled,
                ]);
            }
        });
    }

    public function reset(string $siteAccess): void
    {
        $this->connection->delete(self::TABLE, ['site_access' => $siteAccess]);
    }
}
