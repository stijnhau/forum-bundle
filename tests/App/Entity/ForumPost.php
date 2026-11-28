<?php

declare(strict_types=1);

namespace Stijnhau\ForumBundle\Tests\App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Stijnhau\ForumBundle\Model\AbstractForumPost;

#[ORM\Entity]
class ForumPost extends AbstractForumPost
{
}
