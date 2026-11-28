<?php

declare(strict_types=1);

namespace Stijnhau\ForumBundle\Tests;

use Stijnhau\ForumBundle\Query\ForumReader;
use Stijnhau\ForumBundle\Tests\App\Entity\ForumTopic;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

final class UiTest extends ForumTestCase
{
    public function testAPlayerStartsATopicAndRepliesThroughThePages(): void
    {
        $category = $this->category('General');
        $client = $this->client();
        $client->loginUser($this->user('alice'));

        $crawler = $client->request('GET', '/forum');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.forum-categories', 'General');

        $crawler = $client->click($crawler->selectLink('General')->link());
        $crawler = $client->click($crawler->selectLink('+ New topic')->link());
        $client->submit($crawler->selectButton('Start topic')->form(['post[title]' => 'Hello', 'post[body]' => "Line one\nline two"]));
        self::assertResponseRedirects();
        $crawler = $client->followRedirect();
        self::assertSelectorTextContains('h1', 'Hello');
        self::assertSelectorTextContains('.flash-success', 'Topic started.');
        self::assertStringContainsString('<p>Line one<br>line two</p>', $crawler->filter('.forum-post-body')->html());

        $client->submit($crawler->selectButton('Post reply')->form(['post[body]' => '']));
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form', 'Fill in every field.');

        $client->submit($client->getCrawler()->selectButton('Post reply')->form(['post[body]' => '<p>Welcome!</p>']));
        self::assertResponseRedirects();
        $client->followRedirect();
        self::assertSelectorCount(2, '.forum-post');
        self::assertSelectorNotExists('form[action*="/delete"]');
        self::assertSelectorNotExists('a[href*="/edit"]');
    }

    public function testAModeratorRemovesAPostAndDeletesTheTopic(): void
    {
        $alice = $this->user('alice');
        $topic = new ForumTopic($this->category(), $alice, 'Spam');
        $this->em()->persist($topic);
        $this->em()->flush();
        $forum = $this->service(\Stijnhau\ForumBundle\Service\Forum::class);
        $forum->reply($alice, $topic, 'opening');
        $reply = $forum->reply($alice, $topic, 'buy now');

        $client = $this->client();
        $client->loginUser($this->user('mod', true));
        $crawler = $client->request('GET', '/forum/topic/'.$topic->getId());
        $client->submit($crawler->filter('#post-'.$reply->getId())->selectButton('Remove')->form());
        $client->followRedirect();
        self::assertSelectorTextContains('#post-'.$reply->getId(), 'Removed by mod');

        $client->submit($client->getCrawler()->selectButton('Delete topic')->form());
        self::assertResponseRedirects('/forum/category/'.$topic->getCategory()->getId());
        self::assertNull($this->service(ForumReader::class)->findPublicTopic((int) $topic->getId()));
    }

    public function testTheAdminManagesCategoriesAndOthersAreKeptOut(): void
    {
        $client = $this->client();
        $client->loginUser($this->user('alice'));
        $client->request('GET', '/admin/forum');
        self::assertResponseStatusCodeSame(403);

        $client->loginUser($this->user('admin', true));
        $crawler = $client->request('GET', '/admin/forum');
        self::assertResponseIsSuccessful();
        $client->submit($crawler->selectButton('Create')->form(['category[name]' => 'News', 'category[description]' => 'Updates']));
        self::assertResponseRedirects('/admin/forum', 303);
        $crawler = $client->followRedirect();
        self::assertSelectorTextContains('.forum-admin-categories', 'News');

        $crawler = $client->click($crawler->selectLink('News')->link());
        $client->submit($crawler->selectButton('Save')->form(['category[name]' => 'Announcements']));
        $crawler = $client->followRedirect();
        self::assertSelectorTextContains('.forum-admin-categories', 'Announcements');

        $client->submit($crawler->selectButton('Delete')->form());
        $client->followRedirect();
        self::assertSelectorTextContains('.flash-success', 'Category deleted.');
        self::assertSelectorNotExists('.forum-admin-categories');
    }

    public function testThePagesAreOnlyRoutedWhereTheAppImportsThem(): void
    {
        $paths = array_map(static fn ($route) => $route->getPath(), iterator_to_array($this->service('router')->getRouteCollection()));

        self::assertContains('/forum', $paths);
        self::assertContains('/admin/forum', $paths);
        self::assertNotContains('/', $paths);
        self::assertNotContains('/topic/{id}', $paths);
    }

    public function testAnonymousVisitorsAreDenied(): void
    {
        $this->client()->request('GET', '/forum');
        self::assertResponseStatusCodeSame(401);
    }

    private function client(): KernelBrowser
    {
        return static::getClient();
    }
}
