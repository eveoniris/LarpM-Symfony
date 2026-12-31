<?php

declare(strict_types=1);

namespace App\Service\Html;

use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\Visitor\AttributeSanitizer\AttributeSanitizerInterface;

/**
 * Ne garde de l'attribut style que la mise en forme produite par l'éditeur de texte.
 */
final class StyleAttributeSanitizer implements AttributeSanitizerInterface
{
    private const string COLOR = '#[0-9a-f]{3,8}|[a-z]+|rgba?\([0-9 ,.%]+\)';
    private const string LENGTH = '\d{1,4}(\.\d+)?(px|em|rem|pt|%)?';

    private const array PROPERTIES = [
        'text-align' => 'left|right|center|justify',
        'text-decoration' => 'underline|line-through|none',
        'color' => self::COLOR,
        'background-color' => self::COLOR,
        'padding-left' => self::LENGTH,
        'width' => self::LENGTH,
        'height' => self::LENGTH,
        'float' => 'left|right|none',
        'border-collapse' => 'collapse|separate',
    ];

    public function getSupportedElements(): ?array
    {
        return null;
    }

    public function getSupportedAttributes(): array
    {
        return ['style'];
    }

    public function sanitizeAttribute(
        string $element,
        string $attribute,
        string $value,
        HtmlSanitizerConfig $config,
    ): ?string {
        $declarations = [];
        foreach (explode(';', $value) as $declaration) {
            [$property, $propertyValue] = array_pad(explode(':', $declaration, 2), 2, '');
            $property = strtolower(trim($property));
            $propertyValue = trim($propertyValue);
            $pattern = self::PROPERTIES[$property] ?? null;

            if (null !== $pattern && 1 === preg_match('/^(?:' . $pattern . ')$/iD', $propertyValue)) {
                $declarations[] = $property . ': ' . $propertyValue;
            }
        }

        return [] === $declarations ? null : implode('; ', $declarations) . ';';
    }
}
