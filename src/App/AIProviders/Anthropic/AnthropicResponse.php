<?php

namespace AATXT\App\AIProviders\Anthropic;

use AATXT\App\AIProviders\AIProviderInterface;
use AATXT\App\AIProviders\Contracts\RequiresAuthentication;
use AATXT\App\AIProviders\Contracts\SupportsImageValidation;
use AATXT\App\Configuration\AIProviderConfig;
use AATXT\App\Exceptions\Anthropic\AnthropicException;
use AATXT\App\Infrastructure\Http\HttpClientInterface;
use AATXT\App\Infrastructure\Http\ImageFetcherInterface;
use AATXT\Config\Constants;

/**
 * Anthropic Claude provider for generating alt text using Claude models.
 *
 * The image is sent inline as base64 data rather than by URL: when Anthropic
 * downloads it, a CDN, an optimizer or a firewall may answer with something it
 * cannot decode (AVIF, an HTML challenge page), and sites it cannot reach
 * (local, staging, HTTP auth) do not work at all.
 *
 * Implements SupportsImageValidation and RequiresAuthentication interfaces
 * following the Interface Segregation Principle.
 */
class AnthropicResponse implements AIProviderInterface, SupportsImageValidation, RequiresAuthentication
{
    /**
     * Upper bound for the generated tokens, not a target.
     *
     * Recent Claude models think by default and those tokens count towards the
     * limit, so it leaves room for the answer after the reasoning. 4096 is the
     * highest value accepted by every model, the oldest ones included.
     */
    private const MAX_TOKENS = 4096;

    /**
     * Sent along with the prompt configured by the user, which says what to
     * write but usually not that the reply is used verbatim: without this the
     * model may add a label such as "**Alt text (93 characters):**".
     */
    private const SYSTEM_PROMPT = 'Your entire reply is saved verbatim as the alt attribute of an image on a web page. '
        . 'Reply with the alt text only, as a single line of plain text: no label or heading, no character count, '
        . 'no Markdown, no surrounding quotes, no comments and no alternative versions.';

    /**
     * @var HttpClientInterface
     */
    private $httpClient;

    /**
     * @var AIProviderConfig
     */
    private $config;

    /**
     * @var ImageFetcherInterface
     */
    private $imageFetcher;

    /**
     * @var AnthropicModelsRegistry|null
     */
    private $modelsRegistry;

    /**
     * Constructor.
     *
     * @param HttpClientInterface $httpClient HTTP client for API calls
     * @param AIProviderConfig $config Configuration with API key, prompt, and model
     * @param ImageFetcherInterface $imageFetcher Reads the image bytes to send inline
     * @param AnthropicModelsRegistry|null $modelsRegistry Optional registry used to fall back
     *        to a currently-available model when the configured one has been retired
     */
    public function __construct(
        HttpClientInterface $httpClient,
        AIProviderConfig $config,
        ImageFetcherInterface $imageFetcher,
        ?AnthropicModelsRegistry $modelsRegistry = null
    ) {
        $this->httpClient = $httpClient;
        $this->config = $config;
        $this->imageFetcher = $imageFetcher;
        $this->modelsRegistry = $modelsRegistry;
    }

    /**
     * Get the list of supported MIME types for Anthropic Claude.
     *
     * @return array<string> List of supported MIME types
     */
    public function getSupportedMimeTypes(): array
    {
        return Constants::AATXT_ANTHROPIC_ALLOWED_MIME_TYPES;
    }

    /**
     * Check if a specific MIME type is supported.
     *
     * @param string $mimeType The MIME type to check
     * @return bool True if supported, false otherwise
     */
    public function supportsImage(string $mimeType): bool
    {
        return in_array($mimeType, $this->getSupportedMimeTypes(), true);
    }

    /**
     * Validate that valid credentials are configured.
     *
     * @return bool True if credentials are valid
     */
    public function validateCredentials(): bool
    {
        $apiKey = $this->config->getApiKey();
        return !empty($apiKey) && strlen($apiKey) > 10;
    }

    /**
     * Check if an API key is configured.
     *
     * @return bool True if API key is set
     */
    public function hasApiKey(): bool
    {
        return !empty($this->config->getApiKey());
    }

    /**
     * Make a request to Anthropic Claude API to retrieve a description for the image passed
     *
     * @param string $imageUrl
     * @return string
     * @throws AnthropicException
     */
    public function response(string $imageUrl): string
    {
        $apiKey = $this->config->getApiKey();

        if (empty($apiKey)) {
            throw new AnthropicException('Anthropic API key is missing in plugin settings');
        }

        try {
            $imageData = $this->imageFetcher->fetchAsBase64($imageUrl);
        } catch (\Exception $e) {
            throw new AnthropicException('Unable to read the image: ' . $e->getMessage());
        }

        $mimeType = $this->detectMimeType($imageData);

        if ($mimeType === null) {
            throw new AnthropicException(
                'The image content is not a valid PNG, JPEG, GIF or WebP, whatever its file extension says: ' . $imageUrl
            );
        }

        $payload = [
            "model"      => $this->resolveModel(),
            "max_tokens" => self::MAX_TOKENS,
            "system"     => self::SYSTEM_PROMPT,
            "messages"   => [
                [
                    "role"    => "user",
                    "content" => [
                        [
                            "type"   => "image",
                            "source" => [
                                "type"       => "base64",
                                "media_type" => $mimeType,
                                "data"       => $imageData,
                            ],
                        ],
                        [
                            "type" => "text",
                            "text" => $this->config->getPrompt(),
                        ],
                    ],
                ],
            ],
        ];

        $headers = [
            'Content-Type'      => 'application/json',
            'x-api-key'         => $apiKey,
            'anthropic-version' => Constants::AATXT_API_VERSION,
        ];

        try {
            $data = $this->httpClient->post(Constants::AATXT_ANTHROPIC_ENDPOINT, $headers, $payload);
        } catch (\Exception $e) {
            throw new AnthropicException('HTTP request failed: ' . $e->getMessage());
        }

        $answer = $this->extractText($data);

        if (!$answer) {
            $bodyJson = json_encode($data);
            throw new AnthropicException('Response format unexpected: ' . $bodyJson);
        }

        return $answer;
    }

    /**
     * Extract the first non-empty text block from the response.
     *
     * The text is not necessarily the first block: models that think by default
     * may return one or more "thinking" blocks before it.
     *
     * @param array<string, mixed> $data Decoded API response
     * @return string|null The generated text, or null when there is none
     */
    private function extractText(array $data): ?string
    {
        $blocks = isset($data['content']) && is_array($data['content']) ? $data['content'] : [];

        foreach ($blocks as $block) {
            if (!is_array($block) || ($block['type'] ?? 'text') !== 'text') {
                continue;
            }
            if (isset($block['text']) && is_string($block['text']) && $block['text'] !== '') {
                return $block['text'];
            }
        }

        return null;
    }

    /**
     * Detect the MIME type from the leading bytes of the image.
     *
     * The declared media type has to match the actual content, and the file
     * extension is not reliable: optimization plugins may convert an image
     * while keeping its original name.
     *
     * @param string $imageData The base64-encoded image contents
     * @return string|null The MIME type, or null when the format is not supported
     */
    private function detectMimeType(string $imageData): ?string
    {
        // 16 base64 characters decode to the 12 bytes the longest signature needs.
        $header = (string) base64_decode(substr($imageData, 0, 16));

        if (strncmp($header, "\xFF\xD8\xFF", 3) === 0) {
            return 'image/jpeg';
        }

        if (strncmp($header, "\x89PNG\r\n\x1A\n", 8) === 0) {
            return 'image/png';
        }

        if (strncmp($header, 'GIF87a', 6) === 0 || strncmp($header, 'GIF89a', 6) === 0) {
            return 'image/gif';
        }

        if (strncmp($header, 'RIFF', 4) === 0 && substr($header, 8, 4) === 'WEBP') {
            return 'image/webp';
        }

        return null;
    }

    /**
     * Return the model id to send to the API, transparently falling back to the
     * most recent available model when the configured one is no longer listed
     * by the registry.
     */
    private function resolveModel(): string
    {
        $configured = $this->config->getModel();

        if ($this->modelsRegistry === null || $configured === '') {
            return $configured;
        }

        if ($this->modelsRegistry->isAvailable($configured)) {
            return $configured;
        }

        return $this->modelsRegistry->getDefaultModel();
    }
}
