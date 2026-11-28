<?php

declare(strict_types=1);

namespace Stijnhau\ForumBundle\Tests;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Stijnhau\ForumBundle\Tests\App\Entity\ForumCategory;
use Stijnhau\ForumBundle\Tests\App\Entity\User;
use Stijnhau\ForumBundle\Tests\App\TestKernel;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

abstract class ForumTestCase extends WebTestCase
{
    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    protected function setUp(): void
    {
        parent::setUp();
        static::createClient()->disableReboot();
        $em = $this->em();
        $em->getConnection()->executeStatement('PRAGMA foreign_keys = ON');
        (new SchemaTool($em))->createSchema($em->getMetadataFactory()->getAllMetadata());
    }

    protected function em(): EntityManagerInterface
    {
        return static::getContainer()->get('doctrine.orm.entity_manager');
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $id
     *
     * @return T
     */
    protected function service(string $id): object
    {
        return static::getContainer()->get($id);
    }

    protected function user(string $name, bool $admin = false): User
    {
        $user = new User($name, $admin);
        $this->em()->persist($user);
        $this->em()->flush();

        return $user;
    }

    protected function category(string $name = 'General', int $position = 10): ForumCategory
    {
        $category = new ForumCategory($name, $name.' things', $position);
        $this->em()->persist($category);
        $this->em()->flush();

        return $category;
    }
}
