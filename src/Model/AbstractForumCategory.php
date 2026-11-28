<?php

declare(strict_types=1);

namespace Stijnhau\ForumBundle\Model;

use Doctrine\ORM\Mapping as ORM;

/**
 * A forum category. The app maps a concrete subclass (usually just
 * `#[ORM\Entity] class ForumCategory extends AbstractForumCategory {}`),
 * which may add its own columns - e.g. an owning alliance for a private
 * sub-forum; see ForumScopeInterface for keeping those out of the public
 * forum.
 */
#[ORM\MappedSuperclass]
abstract class AbstractForumCategory implements ForumCategoryInterface
{
    public const int NAME_MAX_LENGTH = 100;
    public const int DESCRIPTION_MAX_LENGTH = 255;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    protected ?int $id = null;

    #[ORM\Column(length: self::NAME_MAX_LENGTH)]
    protected string $name;

    #[ORM\Column(length: self::DESCRIPTION_MAX_LENGTH)]
    protected string $description;

    #[ORM\Column]
    protected int $position;

    public function __construct(string $name, string $description = '', int $position = 0)
    {
        $this->name = $name;
        $this->description = $description;
        $this->position = $position;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): void
    {
        $this->name = $name;
    }

    public function getDescription(): string
    {
        return $this->description;
    }

    public function setDescription(string $description): void
    {
        $this->description = $description;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function setPosition(int $position): void
    {
        $this->position = $position;
    }
}
