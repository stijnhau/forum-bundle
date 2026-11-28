<?php

declare(strict_types=1);

namespace Stijnhau\ForumBundle\Tests\App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Stijnhau\ForumBundle\Model\AbstractForumCategory;

#[ORM\Entity]
class ForumCategory extends AbstractForumCategory
{
}
