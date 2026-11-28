<?php

declare(strict_types=1);

namespace Stijnhau\ForumBundle\Model;

use Doctrine\ORM\Mapping as ORM;

/**
 * A post in a topic. The body is sanitized HTML.
 *
 * Moderation keeps history: the first edit or removal snapshots the pristine
 * body into originalBody (never overwritten after), and a removed post keeps
 * its row with a placeholder body so the thread around it still reads.
 */
#[ORM\MappedSuperclass]
abstract class AbstractForumPost
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    protected ?int $id = null;

    #[ORM\ManyToOne(targetEntity: ForumTopicInterface::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    protected ForumTopicInterface $topic;

    #[ORM\ManyToOne(targetEntity: ForumUserInterface::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    protected ForumUserInterface $author;

    #[ORM\Column(type: 'text')]
    protected string $body;

    #[ORM\Column]
    protected \DateTimeImmutable $createdAt;

    #[ORM\Column(type: 'text', nullable: true)]
    protected ?string $originalBody = null;

    #[ORM\Column(nullable: true)]
    protected ?\DateTimeImmutable $editedAt = null;

    #[ORM\ManyToOne(targetEntity: ForumUserInterface::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    protected ?ForumUserInterface $editedBy = null;

    #[ORM\Column(nullable: true)]
    protected ?\DateTimeImmutable $removedAt = null;

    #[ORM\ManyToOne(targetEntity: ForumUserInterface::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    protected ?ForumUserInterface $removedBy = null;

    public function __construct(AbstractForumTopic $topic, ForumUserInterface $author, string $body, ?\DateTimeImmutable $createdAt = null)
    {
        $this->topic = $topic;
        $this->author = $author;
        $this->body = $body;
        $this->createdAt = $createdAt ?? new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTopic(): AbstractForumTopic
    {
        \assert($this->topic instanceof AbstractForumTopic);

        return $this->topic;
    }

    public function getAuthor(): ForumUserInterface
    {
        return $this->author;
    }

    public function getBody(): string
    {
        return $this->body;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getOriginalBody(): ?string
    {
        return $this->originalBody;
    }

    public function getEditedAt(): ?\DateTimeImmutable
    {
        return $this->editedAt;
    }

    public function getEditedBy(): ?ForumUserInterface
    {
        return $this->editedBy;
    }

    public function getRemovedAt(): ?\DateTimeImmutable
    {
        return $this->removedAt;
    }

    public function getRemovedBy(): ?ForumUserInterface
    {
        return $this->removedBy;
    }

    public function isRemoved(): bool
    {
        return null !== $this->removedAt;
    }

    /** A removed post never also shows as edited - removal is the terminal state. */
    public function isEdited(): bool
    {
        return null !== $this->editedAt && null === $this->removedAt;
    }

    public function edit(string $newBody, ForumUserInterface $editor, \DateTimeImmutable $at): void
    {
        $this->originalBody ??= $this->body;
        $this->body = $newBody;
        $this->editedAt = $at;
        $this->editedBy = $editor;
    }

    public function remove(string $placeholderBody, ForumUserInterface $remover, \DateTimeImmutable $at): void
    {
        $this->originalBody ??= $this->body;
        $this->body = $placeholderBody;
        $this->removedAt = $at;
        $this->removedBy = $remover;
    }
}
