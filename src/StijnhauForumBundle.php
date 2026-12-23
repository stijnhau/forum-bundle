<?php

declare(strict_types=1);

namespace Stijnhau\ForumBundle;

use Stijnhau\ForumBundle\Controller\AdminCategoryController;
use Stijnhau\ForumBundle\Controller\ForumController;
use Stijnhau\ForumBundle\Model\AbstractForumCategory;
use Stijnhau\ForumBundle\Model\AbstractForumPost;
use Stijnhau\ForumBundle\Model\AbstractForumTopic;
use Stijnhau\ForumBundle\Model\ForumCategoryInterface;
use Stijnhau\ForumBundle\Model\ForumTopicInterface;
use Stijnhau\ForumBundle\Model\ForumUserInterface;
use Stijnhau\ForumBundle\Query\ForumReader;
use Stijnhau\ForumBundle\Scope\AllCategoriesArePublic;
use Stijnhau\ForumBundle\Scope\ForumScopeInterface;
use Stijnhau\ForumBundle\Security\ForumPermissions;
use Stijnhau\ForumBundle\Security\PostingGuardInterface;
use Stijnhau\ForumBundle\Security\RateLimitPostingGuard;
use Stijnhau\ForumBundle\Service\CategoryAdmin;
use Stijnhau\ForumBundle\Service\ContentPolicy;
use Stijnhau\ForumBundle\Service\Forum;
use Stijnhau\ForumBundle\Service\RichTextSanitizer;
use Psr\Container\ContainerInterface as PsrContainerInterface;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\tagged_iterator;

/**
 * stijnhau_forum:
 *     user_class: App\Entity\User          # implements ForumUserInterface
 *     category_class: App\Entity\ForumCategory  # extends AbstractForumCategory
 *     topic_class: App\Entity\ForumTopic        # extends AbstractForumTopic
 *     post_class: App\Entity\ForumPost          # extends AbstractForumPost
 *     per_page: 20
 *     body_max_length: 4000
 *     sanitizer: ~           # an HtmlSanitizerInterface service id; default: safe elements
 *     authors_may_delete: false
 *     category_description_required: true
 *     limiter: ~             # a framework.rate_limiter name: topics and replies per user
 *     ui:
 *         enabled: false     # the server-rendered pages (Twig + Form + Security)
 *         admin_role: ROLE_ADMIN
 */
final class StijnhauForumBundle extends AbstractBundle
{
    protected string $extensionAlias = 'stijnhau_forum';

    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->scalarNode('user_class')->isRequired()->cannotBeEmpty()->end()
                ->scalarNode('category_class')->isRequired()->cannotBeEmpty()->end()
                ->scalarNode('topic_class')->isRequired()->cannotBeEmpty()->end()
                ->scalarNode('post_class')->isRequired()->cannotBeEmpty()->end()
                ->integerNode('per_page')->defaultValue(20)->min(1)->end()
                ->integerNode('body_max_length')->defaultValue(4000)->min(1)->end()
                ->scalarNode('sanitizer')->defaultNull()->end()
                ->booleanNode('authors_may_delete')->defaultFalse()->end()
                ->booleanNode('category_description_required')->defaultTrue()->end()
                ->scalarNode('limiter')->defaultNull()->end()
                ->arrayNode('ui')
                    ->canBeEnabled()
                    ->children()
                        ->scalarNode('admin_role')->defaultValue('ROLE_ADMIN')->end()
                    ->end()
                ->end()
            ->end();
    }

    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $configs = $builder->getExtensionConfig($this->extensionAlias);
        $resolve = [];
        foreach ($configs as $config) {
            foreach (['user_class' => ForumUserInterface::class, 'category_class' => ForumCategoryInterface::class, 'topic_class' => ForumTopicInterface::class] as $key => $interface) {
                if (isset($config[$key])) {
                    $resolve[$interface] = $config[$key];
                }
            }
        }

        $builder->prependExtensionConfig('doctrine', ['orm' => [
            'resolve_target_entities' => $resolve,
            'mappings' => [
                'StijnhauForumBundle' => [
                    'type' => 'attribute',
                    'is_bundle' => false,
                    'dir' => __DIR__.'/Model',
                    'prefix' => 'Stijnhau\\ForumBundle\\Model',
                ],
            ],
        ]]);
    }

    /**
     * @param array<string, mixed> $config
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        foreach (['category_class' => AbstractForumCategory::class, 'topic_class' => AbstractForumTopic::class, 'post_class' => AbstractForumPost::class] as $key => $parent) {
            if (class_exists($config[$key]) && !is_subclass_of($config[$key], $parent)) {
                throw new \InvalidArgumentException(\sprintf('stijnhau_forum.%s (%s) must extend %s.', $key, $config[$key], $parent));
            }
        }

        $builder->registerForAutoconfiguration(PostingGuardInterface::class)->addTag('stijnhau_forum.posting_guard');

        $services = $container->services()->defaults()->private();

        $services->set(AllCategoriesArePublic::class);
        $services->alias(ForumScopeInterface::class, AllCategoriesArePublic::class);

        $services->set(RichTextSanitizer::class)
            ->args([null !== $config['sanitizer'] ? service($config['sanitizer']) : null]);

        $services->set(ContentPolicy::class)
            ->args([service(RichTextSanitizer::class), $config['body_max_length']]);

        $services->set(ForumPermissions::class)
            ->args([$config['authors_may_delete']]);

        $services->set(ForumReader::class)
            ->args([
                service('doctrine.orm.entity_manager'),
                service(ForumScopeInterface::class),
                $config['category_class'],
                $config['topic_class'],
                $config['post_class'],
                $config['per_page'],
            ]);

        if (null !== $config['limiter']) {
            $services->set(RateLimitPostingGuard::class)
                ->args([service('limiter.'.$config['limiter'])])
                ->tag('stijnhau_forum.posting_guard', ['priority' => -200]);
        }

        $services->set(Forum::class)
            ->args([
                service('doctrine.orm.entity_manager'),
                service(ForumScopeInterface::class),
                service(ContentPolicy::class),
                service(ForumPermissions::class),
                service(ForumReader::class),
                service('translator'),
                tagged_iterator('stijnhau_forum.posting_guard'),
                $config['topic_class'],
                $config['post_class'],
                service('event_dispatcher')->nullOnInvalid(),
            ]);

        $services->set(CategoryAdmin::class)
            ->args([
                service('doctrine.orm.entity_manager'),
                service(ForumReader::class),
                service(ForumScopeInterface::class),
                service(ContentPolicy::class),
                $config['category_class'],
                $config['category_description_required'],
            ]);

        if ($config['ui']['enabled']) {
            // Not autoconfigured on purpose: autoconfiguring a #[Route]
            // class tags it `routing.controller`, which makes an app's
            // `routing.controllers` import pick the pages up again -
            // unprefixed, on top of the app's own routes. They're only
            // routed where the app imports config/routes*.php.
            foreach ([ForumController::class, AdminCategoryController::class] as $controller) {
                $definition = $services->set($controller)
                    ->autowire()
                    ->tag('controller.service_arguments')
                    ->tag('container.service_subscriber')
                    ->call('setContainer', [service(PsrContainerInterface::class)]);
                if (AdminCategoryController::class === $controller) {
                    $definition->arg('$adminRole', $config['ui']['admin_role']);
                }
            }
        }
    }
}
