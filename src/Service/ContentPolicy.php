<?php

declare(strict_types=1);

namespace Stijnhau\ForumBundle\Service;

use Stijnhau\ForumBundle\Exception\ForumException;
use Stijnhau\ForumBundle\Model\AbstractForumCategory;
use Stijnhau\ForumBundle\Model\AbstractForumTopic;

/**
 * The checks every title, body and category text has to pass - shared by
 * the public forum and by any private sub-forum an app builds on the same
 * entities, so both refuse the same input the same way.
 */
final class ContentPolicy
{
    public function __construct(
        private readonly RichTextSanitizer $sanitizer,
        private readonly int $bodyMaxLength,
    ) {
    }

    public function getBodyMaxLength(): int
    {
        return $this->bodyMaxLength;
    }

    /** @throws ForumException */
    public function title(string $title): string
    {
        $title = trim($title);
        if ('' === $title) {
            throw ForumException::emptyFields();
        }
        if (mb_strlen($title) > AbstractForumTopic::TITLE_MAX_LENGTH) {
            throw ForumException::tooLong();
        }

        return $title;
    }

    /**
     * Sanitized; refused when nothing visible is left or it's too long.
     *
     * @throws ForumException
     */
    public function body(string $body): string
    {
        $sanitized = $this->sanitizer->sanitize(trim($body));
        if (RichTextSanitizer::isBlank($sanitized)) {
            throw ForumException::emptyFields();
        }
        if (mb_strlen($sanitized) > $this->bodyMaxLength) {
            throw ForumException::tooLong();
        }

        return $sanitized;
    }

    /**
     * @return array{string, string} trimmed name and description
     *
     * @throws ForumException
     */
    public function category(string $name, string $description, bool $descriptionRequired = true): array
    {
        $name = trim($name);
        $description = trim($description);
        if ('' === $name || ($descriptionRequired && '' === $description)) {
            throw ForumException::emptyFields();
        }
        if (mb_strlen($name) > AbstractForumCategory::NAME_MAX_LENGTH || mb_strlen($description) > AbstractForumCategory::DESCRIPTION_MAX_LENGTH) {
            throw ForumException::tooLong();
        }

        return [$name, $description];
    }
}
