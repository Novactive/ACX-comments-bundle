<?php

declare(strict_types=1);

namespace ACX\CommentsBundle\Security;

use Ibexa\Bundle\Core\DependencyInjection\Security\PolicyProvider\YamlPolicyProvider;

final class CommentsPolicyProvider extends YamlPolicyProvider
{
    protected function getFiles(): array
    {
        return [__DIR__ . '/../Resources/config/policies.yaml'];
    }
}
