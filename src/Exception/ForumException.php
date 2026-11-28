<?php

declare(strict_types=1);

namespace Stijnhau\ForumBundle\Exception;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * A forum action refused by one of its rules. The message is a key in the
 * `stijnhau_forum` translation domain, so catch it and either translate it
 * (`$e->trans($translator)`) or hand it to a `|trans` filter as-is.
 */
final class ForumException extends \DomainException implements TranslatableInterface
{
    public const string DOMAIN = 'stijnhau_forum';

    /**
     * @param array<string, string|int> $parameters
     */
    public function __construct(string $key, private readonly array $parameters = [])
    {
        parent::__construct($key);
    }

    public static function emptyFields(): self
    {
        return new self('error.empty_fields');
    }

    public static function tooLong(): self
    {
        return new self('error.too_long');
    }

    public static function categoryNotFound(): self
    {
        return new self('error.category_not_found');
    }

    public static function categoryHasTopics(): self
    {
        return new self('error.category_has_topics');
    }

    public static function categoryNameTaken(): self
    {
        return new self('error.category_name_taken');
    }

    public static function notAllowed(): self
    {
        return new self('error.not_allowed');
    }

    public static function postRemoved(): self
    {
        return new self('error.post_removed');
    }

    public static function postingTooFast(): self
    {
        return new self('error.posting_too_fast');
    }

    public static function muted(): self
    {
        return new self('error.muted');
    }

    public function getKey(): string
    {
        return $this->getMessage();
    }

    /**
     * @return array<string, string|int>
     */
    public function getParameters(): array
    {
        return $this->parameters;
    }

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $translator->trans($this->getMessage(), $this->parameters, self::DOMAIN, $locale);
    }
}
