<?php

declare(strict_types=1);

namespace Stijnhau\ForumBundle\Tests\App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Stijnhau\ForumBundle\Model\ForumUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

#[ORM\Entity]
#[ORM\Table(name: 'app_user')]
class User implements UserInterface, ForumUserInterface
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\Column(unique: true)]
        private string $name,
        #[ORM\Column]
        private bool $admin = false,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getForumDisplayName(): string
    {
        return $this->name;
    }

    public function isForumModerator(): bool
    {
        return $this->admin;
    }

    public function getRoles(): array
    {
        return $this->admin ? ['ROLE_USER', 'ROLE_ADMIN'] : ['ROLE_USER'];
    }

    public function getUserIdentifier(): string
    {
        return $this->name;
    }
}
