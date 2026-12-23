<?php

declare(strict_types=1);

namespace Stijnhau\ForumBundle\Tests\App;

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Stijnhau\ForumBundle\StijnhauForumBundle;
use Stijnhau\ForumBundle\Tests\App\Entity\ForumCategory;
use Stijnhau\ForumBundle\Tests\App\Entity\ForumPost;
use Stijnhau\ForumBundle\Tests\App\Entity\ForumTopic;
use Stijnhau\ForumBundle\Tests\App\Entity\User;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

final class TestKernel extends Kernel
{
    use MicroKernelTrait;

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new DoctrineBundle();
        yield new SecurityBundle();
        yield new TwigBundle();
        yield new StijnhauForumBundle();
    }

    public function getProjectDir(): string
    {
        return __DIR__;
    }

    public function getCacheDir(): string
    {
        return sys_get_temp_dir().'/stijnhau_forum_bundle_tests/cache';
    }

    public function getLogDir(): string
    {
        return sys_get_temp_dir().'/stijnhau_forum_bundle_tests/log';
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => 'test',
            'test' => true,
            'http_method_override' => false,
            'session' => ['storage_factory_id' => 'session.storage.factory.mock_file'],
            'csrf_protection' => true,
            'form' => true,
            'translator' => ['default_path' => __DIR__.'/translations', 'fallbacks' => ['en']],
            'default_locale' => 'en',
            'router' => ['utf8' => true],
            'html_sanitizer' => ['sanitizers' => ['forum' => ['allow_safe_elements' => true, 'drop_elements' => ['img']]]],
            'rate_limiter' => ['posting' => ['policy' => 'fixed_window', 'limit' => 20, 'interval' => '1 hour', 'lock_factory' => null, 'storage_service' => InMemoryStorage::class]],
        ]);
        $container->extension('doctrine', [
            'dbal' => ['url' => 'sqlite:///:memory:'],
            'orm' => [
                'mappings' => [
                    'TestApp' => [
                        'type' => 'attribute',
                        'is_bundle' => false,
                        'dir' => __DIR__.'/Entity',
                        'prefix' => 'Stijnhau\ForumBundle\Tests\App\Entity',
                    ],
                ],
            ],
        ]);
        $container->extension('security', [
            'providers' => ['users' => ['entity' => ['class' => User::class, 'property' => 'name']]],
            'firewalls' => ['main' => ['lazy' => true, 'provider' => 'users']],
        ]);
        $container->extension('twig', ['default_path' => __DIR__.'/templates']);
        $container->extension('stijnhau_forum', [
            'user_class' => User::class,
            'category_class' => ForumCategory::class,
            'topic_class' => ForumTopic::class,
            'post_class' => ForumPost::class,
            'per_page' => 3,
            'limiter' => 'posting',
            'sanitizer' => 'html_sanitizer.sanitizer.forum',
            'ui' => ['enabled' => true],
        ]);
        $container->services()
            ->set(PostingGuard::class)->public()->autoconfigure()
            ->set(InMemoryStorage::class);
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        // Like an app's config/routes.yaml - must not pick up the bundle's pages.
        $routes->import('routing.controllers');
        $routes->import('@StijnhauForumBundle/config/routes.php')->prefix('/forum', false);
        $routes->import('@StijnhauForumBundle/config/routes_admin.php')->prefix('/admin/forum', false);
    }
}
