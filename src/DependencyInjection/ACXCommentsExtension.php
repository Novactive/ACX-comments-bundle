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

namespace ACX\CommentsBundle\DependencyInjection;

use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Loader\YamlFileLoader;

final class ACXCommentsExtension extends Extension implements PrependExtensionInterface
{
    public function load(array $configs, ContainerBuilder $container): void
    {
        $config = $this->processConfiguration(new Configuration(), $configs);
        $container->setParameter('acx_comments.content_types', $config['content_types']);
        $container->setParameter('acx_comments.akismet.api_key', $config['akismet']['api_key']);
        $container->setParameter('acx_comments.akismet.test_mode', $config['akismet']['test_mode']);

        $container->setParameter('acx_comments.notifications', $config['notifications']);
        $container->setParameter('acx_comments.spam_retention_days', $config['spam_retention_days']);

        $loader = new YamlFileLoader($container, new FileLocator(__DIR__ . '/../Resources/config'));
        $loader->load('services.yaml');
    }

    public function prepend(ContainerBuilder $container): void
    {
        // 5 commentaires par IP toutes les 10 minutes.
        $container->prependExtensionConfig('framework', [
            'rate_limiter' => [
                'acx_comments' => [
                    'policy' => 'sliding_window',
                    'limit' => 5,
                    'interval' => '10 minutes',
                    'lock_factory' => null,
                ],
            ],
        ]);
    }
}
