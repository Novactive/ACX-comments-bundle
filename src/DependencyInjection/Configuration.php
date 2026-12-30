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

use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;

final class Configuration implements ConfigurationInterface
{
    public function getConfigTreeBuilder(): TreeBuilder
    {
        $treeBuilder = new TreeBuilder('acx_comments');
        $treeBuilder->getRootNode()
            ->children()
                ->arrayNode('content_types')
                    ->info('Types ouverts aux commentaires tant que rien n\'est enregistré dans le back-office')
                    ->scalarPrototype()->end()
                    ->defaultValue(['article'])
                ->end()
                ->arrayNode('notifications')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->arrayNode('recipients')
                            ->info('E-mails des modérateurs. Vide : pas de notification')
                            ->scalarPrototype()->end()
                        ->end()
                        ->scalarNode('sender')->info('Adresse d\'expédition')->defaultNull()->end()
                        ->scalarNode('moderation_url')->info('Adresse complète de l\'écran de modération')->defaultNull()->end()
                        ->scalarNode('locale')->defaultValue('fr')->end()
                    ->end()
                    ->validate()
                        ->ifTrue(static fn (array $v): bool => $v['recipients'] && !$v['sender'])
                        ->thenInvalid('"sender" est obligatoire quand "recipients" est renseigné.')
                    ->end()
                ->end()
                ->integerNode('spam_retention_days')
                    ->info('Durée de conservation des indésirables')
                    ->min(1)
                    ->defaultValue(30)
                ->end()
                ->arrayNode('akismet')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('api_key')
                            ->info('Clé API Akismet. Vide : filtre désactivé')
                            ->defaultNull()
                        ->end()
                        ->booleanNode('test_mode')
                            ->info('Signale à Akismet que les envois sont des tests')
                            ->defaultFalse()
                        ->end()
                    ->end()
                ->end()
            ->end();

        return $treeBuilder;
    }
}
