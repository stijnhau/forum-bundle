<?php

declare(strict_types=1);

namespace Stijnhau\ForumBundle\Tests;

use Stijnhau\ForumBundle\Event\PostRemovedEvent;
use Stijnhau\ForumBundle\Event\TopicDeletedEvent;
use Stijnhau\ForumBundle\Exception\ForumException;
use Stijnhau\ForumBundle\Query\ForumReader;
use Stijnhau\ForumBundle\Service\Forum;
use Stijnhau\ForumBundle\Tests\App\Entity\ForumPost;
use Stijnhau\ForumBundle\Tests\App\PostingGuard;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

final class ForumServiceTest extends ForumTestCase
{
    public function testStartingATopicStoresTheOpeningPostSanitized(): void
    {
        $alice = $this->user('alice');
        $topic = $this->forum()->startTopic($alice, $this->category(), '  Hello  ', '<p>Hi <script>alert(1)</script><strong>all</strong></p>');

        self::assertSame('Hello', $topic->getTitle());
        $opening = $this->reader()->openingPost($topic);
        self::assertNotNull($opening);
        self::assertSame('<p>Hi <strong>all</strong></p>', $opening->getBody());
        self::assertSame($alice, $opening->getAuthor());
    }

    public function testTheAppsOwnSanitizerIsUsed(): void
    {
        $topic = $this->forum()->startTopic($this->user('alice'), $this->category(), 'Hello', '<p>Hi<img src="https://example.com/x.png"></p>');

        self::assertSame('<p>Hi</p>', $this->reader()->openingPost($topic)?->getBody());
    }

    public function testEmptyOrTooLongInputIsRefused(): void
    {
        $alice = $this->user('alice');
        $category = $this->category();

        foreach ([['', '<p>x</p>', 'error.empty_fields'], ['T', '<p><br></p>', 'error.empty_fields'], [str_repeat('x', 151), 'b', 'error.too_long'], ['T', str_repeat('y', 4001), 'error.too_long']] as [$title, $body, $key]) {
            try {
                $this->forum()->startTopic($alice, $category, $title, $body);
                self::fail('Expected '.$key);
            } catch (ForumException $e) {
                self::assertSame($key, $e->getKey());
            }
        }
        self::assertSame(0, $this->reader()->countTopics($category));
    }

    public function testPostingTooFastIsRefusedPerUserButRefusedPostsDoNotCount(): void
    {
        [$alice, $bob, $category] = [$this->user('alice'), $this->user('bob'), $this->category()];
        $guard = $this->service(PostingGuard::class);

        $guard->muted = ['alice'];
        for ($i = 0; $i < 25; ++$i) {
            try {
                $this->forum()->startTopic($alice, $category, 'Muted', '<p>x</p>');
                self::fail('Expected a refusal.');
            } catch (ForumException $e) {
                self::assertSame('error.muted', $e->getKey());
            }
        }
        $guard->muted = [];

        // Topics and replies share the 20 in TestKernel.
        $topic = $this->forum()->startTopic($alice, $category, 'Hello', '<p>x</p>');
        for ($i = 1; $i < 20; ++$i) {
            $this->forum()->reply($alice, $topic, '<p>x</p>');
        }
        $this->forum()->reply($bob, $topic, '<p>x</p>');

        $this->expectExceptionObject(ForumException::postingTooFast());
        $this->forum()->reply($alice, $topic, '<p>x</p>');
    }

    public function testPostingGuardsCanRefuse(): void
    {
        $this->service(PostingGuard::class)->muted = ['mallory'];

        $this->expectExceptionObject(ForumException::muted());
        $this->forum()->startTopic($this->user('mallory'), $this->category(), 'Hi', 'there');
    }

    public function testAReplyBumpsTheTopicAndPagesAreClamped(): void
    {
        $alice = $this->user('alice');
        $topic = $this->forum()->startTopic($alice, $this->category(), 'T', 'first', new \DateTimeImmutable('2026-01-01 10:00'));
        foreach (range(1, 4) as $i) {
            $this->forum()->reply($alice, $topic, 'reply '.$i, new \DateTimeImmutable('2026-01-02 10:0'.$i));
        }

        self::assertEquals(new \DateTimeImmutable('2026-01-02 10:04'), $topic->getUpdatedAt());
        $last = $this->reader()->postsPage($topic, 99);
        self::assertSame(2, $last->page);
        self::assertSame(2, $last->totalPages);
        self::assertSame(['reply 3', 'reply 4'], array_map(static fn (ForumPost $p) => $p->getBody(), $last->items));

        $replies = $this->reader()->repliesPage($topic, 2);
        self::assertSame(2, $replies->totalPages);
        self::assertSame(4, $replies->totalItems);
        self::assertSame(['reply 4'], array_map(static fn (ForumPost $p) => $p->getBody(), $replies->items));

        $summary = $this->reader()->topicsPage($topic->getCategory(), 1)->items[0];
        self::assertSame(4, $summary->replyCount);
    }

    public function testOnlyModeratorsEditAndRemoveAndTheOriginalIsKept(): void
    {
        $alice = $this->user('alice');
        $mod = $this->user('mod', true);
        $topic = $this->forum()->startTopic($alice, $this->category(), 'T', 'first');
        $post = $this->forum()->reply($alice, $topic, 'rude words');

        try {
            $this->forum()->editPost($alice, $post, 'nicer');
            self::fail('Authors may not edit.');
        } catch (ForumException $e) {
            self::assertSame('error.not_allowed', $e->getKey());
        }

        $removed = [];
        $this->service(EventDispatcherInterface::class)->addListener(PostRemovedEvent::class, function (PostRemovedEvent $e) use (&$removed): void {
            $removed[] = $e->isByAuthor();
        });

        $this->forum()->editPost($mod, $post, 'kind words');
        $this->forum()->removePost($mod, $post);

        self::assertTrue($post->isRemoved());
        self::assertFalse($post->isEdited());
        self::assertSame('rude words', $post->getOriginalBody());
        self::assertSame('<p>Removed by mod</p>', $post->getBody());
        self::assertSame([false], $removed);

        $this->expectExceptionObject(ForumException::postRemoved());
        $this->forum()->editPost($mod, $post, 'again');
    }

    public function testDeletingIsForModeratorsAndKeepsTheOpeningPost(): void
    {
        $alice = $this->user('alice');
        $mod = $this->user('mod', true);
        $topic = $this->forum()->startTopic($alice, $this->category(), 'T', 'first');
        $reply = $this->forum()->reply($alice, $topic, 'second');

        foreach ([fn () => $this->forum()->deletePost($alice, $reply), fn () => $this->forum()->deleteTopic($alice, $topic)] as $attempt) {
            try {
                $attempt();
                self::fail('Authors may not delete unless authors_may_delete is on.');
            } catch (ForumException $e) {
                self::assertSame('error.not_allowed', $e->getKey());
            }
        }

        try {
            $this->forum()->deletePost($mod, $this->reader()->openingPost($topic));
            self::fail('The opening post goes with its topic.');
        } catch (ForumException $e) {
            self::assertSame('error.delete_topic_instead', $e->getKey());
        }

        $this->forum()->deletePost($mod, $reply);
        self::assertSame(1, $this->reader()->countPosts($topic));

        $deleted = 0;
        $this->service(EventDispatcherInterface::class)->addListener(TopicDeletedEvent::class, function () use (&$deleted): void {
            ++$deleted;
        });
        $id = $topic->getId();
        $this->forum()->deleteTopic($mod, $topic);
        $this->em()->clear();
        self::assertNull($this->reader()->findPublicTopic($id));
        self::assertSame(0, $this->em()->getRepository(ForumPost::class)->count([]));
        self::assertSame(1, $deleted);
    }

    private function forum(): Forum
    {
        return $this->service(Forum::class);
    }

    private function reader(): ForumReader
    {
        return $this->service(ForumReader::class);
    }
}
