<?php

namespace AATXT\App\AIProviders\Decorators;

/**
 * Decorator that cleans the response from unwanted characters.
 *
 * This decorator applies text cleaning to the response from any AI provider,
 * removing unwanted characters like extra quotes, multiple spaces, and HTML entities.
 *
 * Example usage:
 * ```php
 * $cleanProvider = new CleaningDecorator($originalProvider);
 * $altText = $cleanProvider->response($imageUrl);
 * // Response is automatically cleaned
 * ```
 *
 * @package AATXT\App\AIProviders\Decorators
 */
final class CleaningDecorator extends AIProviderDecorator
{
    /**
     * Patterns to remove from the response.
     *
     * @var array<string>
     */
    private const CLEANING_PATTERNS = [
        '/\"/',        // Double quotes
        '/\s\s+/',     // Two or more consecutive whitespaces
        '/&quot;/',    // HTML entity for double quotes
    ];

    /**
     * A leading label announcing the alt text, e.g. "**Alt text (93 characters):**",
     * "Alt-Text:" or "Ecco il testo alternativo:".
     *
     * It only matches when the label names the alt text itself, so that a
     * legitimate colon ("Movie poster: two women...") is left alone.
     */
    private const LABEL_PATTERN = '/^[^:\n]{0,40}?'
        . '(?:\balt[\s-]*(?:text|tag|attribut)'            // Alt text, Alt-Text, alt attribute
        . '|\b(?:testo|texto|texte)\s+alt(?:ernati\w*)?\b' // testo alternativo, texte alternatif
        . '|\balternati\w*[\s-]?te(?:xt|kst))'            // Alternativtext, alternatieve tekst
        . '[^:\n]{0,40}[:\n][\s*_]*/iu';

    /**
     * Get the cleaned response from the provider.
     *
     * Calls the wrapped provider's response method and cleans the result.
     *
     * @param string $imageUrl The URL of the image to analyze
     * @return string The cleaned alt text
     */
    public function response(string $imageUrl): string
    {
        $response = $this->provider->response($imageUrl);
        return $this->cleanString($response);
    }

    /**
     * Clean response string from unwanted characters.
     *
     * Removes:
     * - A leading "Alt text:" label, in the most common languages
     * - Markdown bold markers (**)
     * - Double quotes (")
     * - Multiple consecutive whitespaces
     * - HTML quote entities (&quot;)
     *
     * @param string $text The text to clean
     * @return string The cleaned text
     */
    private function cleanString(string $text): string
    {
        $text = $this->removeLabel($text);
        $cleaned = preg_replace(self::CLEANING_PATTERNS, '', $text);

        // preg_replace returns null on error, fallback to original
        if ($cleaned === null) {
            return trim($text);
        }

        return trim($cleaned);
    }

    /**
     * Remove the leading label and the Markdown bold markers.
     *
     * Must run before the whitespace cleaning, which would join the label to
     * the text when they are on separate lines.
     */
    private function removeLabel(string $text): string
    {
        $text = trim($text);
        $unlabelled = preg_replace(self::LABEL_PATTERN, '', $text);

        // Null on error (e.g. invalid UTF-8), empty when there was nothing but the label
        if ($unlabelled === null || $unlabelled === '') {
            $unlabelled = $text;
        }

        return str_replace('**', '', $unlabelled);
    }
}
