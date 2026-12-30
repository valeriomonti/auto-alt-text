# Change Log
All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](http://keepachangelog.com/)
and this project adheres to [Semantic Versioning](http://semver.org/).

## [Unreleased]

## [v3.0.5] - 2026-12-30

### Fixed
- Send the image to Anthropic inline as base64 data instead of by URL: when Anthropic downloads the image itself, a CDN, an optimization plugin or a firewall may serve content it cannot decode, and the generation failed with an HTTP 400 (`media_processing_failed`). It now also works on sites Anthropic cannot reach (local, staging, HTTP authentication)
- Detect the media type sent to Anthropic from the image content instead of trusting the file extension, and report unsupported content in the error log without calling the API
- Read the first text block of the Anthropic response instead of the first block, which is a `thinking` one when the model returns its reasoning before the answer
- Remove the label (e.g. `**Alt text (93 characters):**`) and the Markdown bold markers that some models add to the alt text, for every provider, and instruct Anthropic to reply with the alt text only

### Changed
- Raise the Anthropic `max_tokens` limit from 1024 to 4096, since the reasoning tokens count towards it

## [v3.0.4] - 2026-11-27

### Fixed
Fix the "Implicitly marking parameter as nullable is deprecated" notices emitted by the bundled PHP-DI library on PHP 8.4 and 8.5, which on some setups (e.g. Sage/Acorn themes) also caused a fatal "headers already sent" error in the admin

### Changed
Run Strauss automatically after `composer install`, with a guard against running it twice
Update development dependencies flagged by Dependabot (composer/composer, league/flysystem, vite, postcss-selector-parser)

## [v3.0.3] - 2026-08-24

### Changed
Test plugin on WordPress 7.1

## [v3.0.2] - 2026-08-24

### Fixed
- Pin the outbound API requests to IPv4: cURL prefers the IPv6 address, and Google geolocates several datacenter IPv6 ranges outside the regions where the Gemini API is offered, so the generation failed with an HTTP 400 about the caller's location on hosts where the very same request succeeds over IPv4
- Explain in the error log that a rejection based on the caller's location depends on the server outbound IP, not on the API key or the plan
- Request a `low` thinking level from Gemini instead of `minimal`: the accepted levels differ per model and are not exposed by the models endpoint, so a newly released model could reach the settings dropdown and then refuse every request, as Gemini 3.7 Flash does

## [v3.0.1] - 2026-08-14
First 3.x release published on the WordPress.org repository: v3.0.0 was tagged on GitHub but never shipped, so users upgrade from v2.8.2 straight to this version.

### Added
- Add the Gemini 3.6 Flash model, now used as the fallback when the configured one is no longer available

### Fixed
- Send the image to Gemini inline as base64 data instead of by URL: the Interactions API does not fetch image URLs on our behalf, so the generation failed on every site Google cannot reach (local, staging, HTTP authentication)
- Avoid duplicate entries in the error log

### Changed
- Request a `minimal` thinking level from Gemini: recent flash models think by default and spend tokens even on a 125 character alt text

## [v3.0.0] - 2026-07-28
### Added
- Implement the Google Gemini API as an alternative for generating alt text, with its own API Key, model and prompt options
- Fill missing alt text on images rendered in the post content: on the front-end, images without an alt text inherit the one stored in the media library, without modifying the saved content
- Add the "Automatically render alt text in content" option to enable/disable the content rendering (disabled by default)
- Add the `aatxt_content_alt_text_enabled` and `aatxt_content_image_alt_text` filters to control the content rendering
- Retrieve the available OpenAI and Gemini models automatically from the provider APIs, with a cached list refreshed when the API Key is saved
- Show an admin notice when the previously selected OpenAI or Gemini model is no longer available, falling back to the least expensive available model until a new one is chosen

### Changed
- Replace the admin-ajax call for the single image generation with a REST API endpoint (`POST /auto-alt-text/v1/generate-alt-text`), protected by the `wp_rest` nonce and an `edit_post` permission callback
- Update the Italian translations and the translation template
- Update Vite and the Composer dependencies

## [v2.8.2] - 2026-06-04
### Changed
- Improve compatibility scoping vendor dependencies

## [v2.8.1] - 2026-06-01
### Changed
- Update available Claude models

## [v2.8.0] - 2026-03-25
### Changed
- Implement WP CLI commands for generating alt text

## [v2.7.0] - 2026-01-31
### Changed
- Migrate to the Responses API from the Chat Completion API for OpenAI
- Remove o1 Mini deprecated model

## [v2.6.2] - 2026-01-30
### Changed
- Replace hardcoded Openai model with the one selected from the user
- Update phpunit
- Update Vite

## [v2.6.1] - 2026-01-21
### Changed
- Avoid to truncate alt text too long

## [v2.6.0] - 2026-01-12
### Changed
- Implement solid principles
- Use design patterns
- Implement tests
- Preserve Media Library pagination when redirecting after bulk action

## [v2.5.3] - 2025-12-06
### Changed
- Protect the plugin from Cross-Site Request Forgery attacks

## [v2.5.2] - 2025-10-15
### Changed
- Enable the use of OpenAI's GPT-5, GPT-5 Mini and GPT-5 nano models.

## [v2.5.1] - 2025-10-05
### Changed
- Replace a deprecated Azure Computer Vision api version.

## [v2.5.0] - 2025-09-20
### Changed
- Implement the Anthropic API as an alternative for generating alt text.

## [v2.4.2] - 2025-06-21
### Changed
- Modify documentation and build again the assets

## [v2.4.1] - 2025-06-18
### Changed
- Fixed: Alt text now correctly persists when generated from both the post media overlay and the main Media Library.

## [v2.4.0] - 2025-06-15
### Changed
- Introduce two new plugin-specific constants, `AATXT_ENCRYPTION_KEY` and `AATXT_ENCRYPTION_SALT`, allowing API keys to be encrypted independently of WordPress’s own salts.
- Implement automatic migration of existing encrypted API keys: on upgrade, keys encrypted with the old WP salts are decrypted (if possible) and re-encrypted with the new plugin key.
- Add an optional info notice on the Auto Alt Text options page showing the ready-to-copy `define()` statements for `wp-config.php`.
- Maintain full backward-compatibility: if the new constants are not defined, the plugin continues to use the WordPress `LOGGED_IN_KEY`/`LOGGED_IN_SALT` fallback without interruption.

## [v2.3.4] - 2025-06-13
### Changed
- Displays an error message in the administration area if the WordPress salt keys were changed after the OpenAI API key was set. The message asks the user to enter the OpenAI API key again.
- Update npm packages

## [v2.3.3] - 2025-04-08
### Changed
- Fix a return type error in the alt text generation
 
## [v2.3.2] - 2025-04-02
### Changed
- Avoid generating alt text for not supported mime types
- Hide the 'Generate Alt Text' button in media library for unsupported mime types
- Update npm packages

## [v2.3.1] - 2025-02-18
### Changed
- Tested up to WordPress 6.7.2

## [v2.3.0] - 2025-02-17
### Changed
- Preserves alt tags already present in images by preventing them from being overwritten by those generated by the plugin

### Changed
- Allow users to select the preferred Openai model for generating alt text
- Update npm packages

## [v2.2.0] - 2024-10-28

### Changed
- Allow users to select the preferred Openai model for generating alt text

## [v2.1.0] - 2024-08-19

### Changed
- Allow users to generate the alt text for each individual image in the media library

## [v2.0.0] - 2024-06-11

### Changed
- Set a maximum timeout of 90 seconds for OpenAI requests
- Implement the gpt-4o model for generating alt text
- Implement gpt-4-turbo template for fallback alt text generation
- Remove gpt-4 and gpt-3.5 templates as fallback options


## [v1.3.0] - 2024-05-02

### Changed
- Implement bulk alt text generation for images already in the media library
- Update Vite package
- Implement github actions for automatic release

## [v1.2.4] - 2024-03-03

### Changed
- Code refactoring
- DB security improvements


## [v1.2.3] - 2024-02-15

### Changed
- Code refactoring

## [v1.2.2] - 2024-02-07

### Added
- Database log management

### Changed
- Escape all output
- Add AATXT_ prefix
- Update Vite dependencies

### Removed
- File log management

## [v1.1.0] - 2023-12-19

- Initial release

 