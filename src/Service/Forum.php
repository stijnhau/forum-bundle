<?php

declare(strict_types=1);

namespace Stijnhau\ForumBundle\Service;

use Doctrine\ORM\EntityManagerInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Stijnhau\ForumBundle\Event\ForumEvent;
use Stijnhau\ForumBundle\Event\PostCreatedEvent;
use Stijnhau\ForumBundle\Event\PostDeletedEvent;
use Stijnhau\ForumBundle\Event\PostEditedEvent;
use Stijnhau\ForumBundle\Event\PostRemovedEvent;
use Stijnhau\ForumBundle\Event\TopicCreatedEvent;
use Stijnhau\ForumBundle\Event\TopicDeletedEvent;
use Stijnhau\ForumBundle\Exception\ForumException;
use Stijnhau\ForumBundle\Model\AbstractForumCategory;
use Stijnhau\ForumBundle\Model\AbstractForumPost;
use Stijnhau\ForumBundle\Model\AbstractForumTopic;
use Stijnhau\ForumBundle\Model\ForumUserInterface;
use Stijnhau\ForumBundle\Query\ForumReader;
use Stijnhau\ForumBundle\Scope\ForumScopeInterface;
use Stijnhau\ForumBundle\Security\ForumPermissions;
use Stijnhau\ForumBundle\Security\PostingGuardInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Everything that changes the public forum: starting a topic, replying,
 * and moderating (editing/removing a post, deleting a topic or a reply),
 * with every rule each has to pass. Refusals are ForumExceptions.
 *
 * Only public categories (ForumScopeInterface) are reachable here - an
 * app's private sub-forums keep their own membership rules and can reuse
 * ContentPolicy and the entities directly.
 */
final class Forum
{
    /**
     * @param iterable<PostingGuardInterface>   $postingGuards
     * @param class-string<AbstractForumTopic> $topicClass
     * @param class-string<AbstractForumPost>  $postClass
     */
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ForumScopeInterface $scope,
        private readonly ContentPolicy $policy,
        private readonly ForumPermissions $permissions,
        private readonly ForumReader $reader,
        private readonly TranslatorInterface $translator,
        private readonly iterable $postingGuards,
        private readonly string $topicClass,
        private readonly string $postClass,
        private readonly ?EventDispatcherInterface $eventDispatcher = null,
    ) {
    }

    /** @throws ForumException */
    public function startTopic(ForumUserInterface $author, ?AbstractForumCategory $category, string $title, string $body, ?\DateTimeImmutable $now = null): AbstractForumTopic
    {
        $now ??= new \DateTimeImmutable();
        $this->assertMayPost($author, $now);
        if (null === $category || !$this->scope->isPublic($category)) {
            throw ForumException::categoryNotFound();
        }

        $title = $this->policy->title($title);
        $body = $this->policy->body($body);

        $topic = new ($this->topicClass)($category, $author, $title, $now);
        $post = new ($this->postClass)($topic, $author, $body, $now);
        $this->entityManager->persist($topic);
        $this->entityManager->persist($post);
        $this->entityManager->flush();

        $this->dispatch(new TopicCreatedEvent($author, $topic, $post));

        return $topic;
    }

    /** @throws ForumException */
    public function reply(ForumUserInterface $author, AbstractForumTopic $topic, string $body, ?\DateTimeImmutable $now = null): AbstractForumPost
    {
        $now ??= new \DateTimeImmutable();
        $this->assertMayPost($author, $now);
        $this->assertPublic($topic);

        $post = new ($this->postClass)($topic, $author, $this->policy->body($body), $now);
        $this->entityManager->persist($post);
        $topic->touch($now);
        $this->entityManager->flush();

        $this->dispatch(new PostCreatedEvent($author, $topic, $post));

        return $post;
    }

    /**
     * A moderator rewriting a post; the original is kept (getOriginalBody()).
     *
     * @throws ForumException
     */
    public function editPost(ForumUserInterface $editor, AbstractForumPost $post, string $body, ?\DateTimeImmutable $now = null): void
    {
        $this->assertPublic($post->getTopic());
        if (!$this->permissions->canModerate($editor)) {
            throw ForumException::notAllowed();
        }
        if ($post->isRemoved()) {
            throw ForumException::postRemoved();
        }

        $post->edit($this->policy->body($body), $editor, $now ?? new \DateTimeImmutable());
        $this->entityManager->flush();

        $this->dispatch(new PostEditedEvent($editor, $post->getTopic(), $post));
    }

    /**
     * A moderator hiding a post: it stays in the thread as "removed by ...".
     *
     * @throws ForumException
     */
    public function removePost(ForumUserInterface $remover, AbstractForumPost $post, ?\DateTimeImmutable $now = null): void
    {
        $this->assertPublic($post->getTopic());
        if (!$this->permissions->canModerate($remover)) {
            throw ForumException::notAllowed();
        }
        if ($post->isRemoved()) {
            throw ForumException::postRemoved();
        }

        $placeholder = $this->translator->trans('post.removed_by', ['%name%' => $remover->getForumDisplayName()], ForumException::DOMAIN);
        $post->remove('<p>'.htmlspecialchars($placeholder, \ENT_QUOTES | \ENT_HTML5, 'UTF-8').'</p>', $remover, $now ?? new \DateTimeImmutable());
        $this->entityManager->flush();

        $this->dispatch(new PostRemovedEvent($remover, $post->getTopic(), $post));
    }

    /**
     * The topic and every post in it, gone for good.
     *
     * @throws ForumException
     */
    public function deleteTopic(ForumUserInterface $actor, AbstractForumTopic $topic): void
    {
        $this->assertPublic($topic);
        if (!$this->permissions->canDeleteTopic($actor, $topic)) {
            throw ForumException::notAllowed();
        }

        $this->dispatch(new TopicDeletedEvent($actor, $topic));
        $this->entityManager->remove($topic);
        $this->entityManager->flush();
    }

    /**
     * One reply, gone for good. The opening post can't go on its own -
     * delete the topic instead.
     *
     * @throws ForumException
     */
    public function deletePost(ForumUserInterface $actor, AbstractForumPost $post): void
    {
        $this->assertPublic($post->getTopic());
        if (!$this->permissions->canDeletePost($actor, $post)) {
            throw ForumException::notAllowed();
        }
        if ($this->reader->isOpeningPost($post)) {
            throw new ForumException('error.delete_topic_instead');
        }

        $this->dispatch(new PostDeletedEvent($actor, $post->getTopic(), $post));
        $this->entityManager->remove($post);
        $this->entityManager->flush();
    }

    private function assertMayPost(ForumUserInterface $author, \DateTimeImmutable $now): void
    {
        foreach ($this->postingGuards as $guard) {
            $guard->assertMayPost($author, $now);
        }
    }

    private function assertPublic(AbstractForumTopic $topic): void
    {
        if (!$this->scope->isPublic($topic->getCategory())) {
            throw ForumException::categoryNotFound();
        }
    }

    private function dispatch(ForumEvent $event): void
    {
        $this->eventDispatcher?->dispatch($event);
    }
}
