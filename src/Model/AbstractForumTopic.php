<?php

declare(strict_types=1);

namespace Stijnhau\ForumBundle\Model;

use Doctrine\ORM\Mapping as ORM;

/**
 * A topic: a title in a category. Its opening post is simply its first
 * post - the topic itself holds no body. updatedAt moves with every reply,
 * which is what a category lists its topics by.
 */
#[ORM\MappedSuperclass]
abstract class AbstractForumTopic implements ForumTopicInterface
{
    public const int TITLE_MAX_LENGTH = 150;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    protected ?int $id = null;

    #[ORM\ManyToOne(targetEntity: ForumCategoryInterface::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    protected ForumCategoryInterface $category;

    #[ORM\ManyToOne(targetEntity: ForumUserInterface::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    protected ForumUserInterface $author;

    #[ORM\Column(length: self::TITLE_MAX_LENGTH)]
    protected string $title;

    #[ORM\Column]
    protected \DateTimeImmutable $createdAt;

    #[ORM\Column]
    protected \DateTimeImmutable $updatedAt;

    public function __construct(AbstractForumCategory $category, ForumUserInterface $author, string $title, ?\DateTimeImmutable $createdAt = null)
    {
        $this->category = $category;
        $this->author = $author;
        $this->title = $title;
        $this->createdAt = $createdAt ?? new \DateTimeImmutable();
        $this->updatedAt = $this->createdAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCategory(): AbstractForumCategory
    {
        \assert($this->category instanceof AbstractForumCategory);

        return $this->category;
    }

    public function getAuthor(): ForumUserInterface
    {
        return $this->author;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function setTitle(string $title): void
    {
        $this->title = $title;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function touch(\DateTimeImmutable $at): void
    {
        $this->updatedAt = $at;
    }
}
