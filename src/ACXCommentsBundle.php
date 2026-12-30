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

namespace ACX\CommentsBundle;

use ACX\CommentsBundle\Security\CommentsPolicyProvider;
use Ibexa\Bundle\Core\DependencyInjection\IbexaCoreExtension;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Bundle\Bundle;

final class ACXCommentsBundle extends Bundle
{
    public function build(ContainerBuilder $container): void
    {
        parent::build($container);

        /** @var IbexaCoreExtension $ibexa */
        $ibexa = $container->getExtension('ibexa');
        $ibexa->addPolicyProvider(new CommentsPolicyProvider());
    }
}
