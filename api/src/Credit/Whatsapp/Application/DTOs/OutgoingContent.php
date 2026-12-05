<?php

declare(strict_types=1);

namespace Src\Credit\Whatsapp\Application\DTOs;

/** What the system sends: a free text, which WhatsApp allows only as an answer, or the approved template of the notice. */
final readonly class OutgoingContent
{
    /** @param  list<string>  $parameters values of the template, in order */
    private function __construct(
        public ?string $text,
        public array $parameters,
    ) {}

    /** A free text, to answer a customer who wrote first. */
    public static function text(string $text): self
    {
        return new self($text, []);
    }

    /**
     * The template of the automatic notice, with its values in order.
     *
     * @param  list<string>  $parameters
     */
    public static function notice(array $parameters): self
    {
        return new self(null, $parameters);
    }

    /** Whether it is the template of the notice. */
    public function isNotice(): bool
    {
        return $this->text === null;
    }
}
