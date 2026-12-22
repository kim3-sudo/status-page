<?php

namespace Tests\Regression;

use PHPUnit\Framework\TestCase;

/**
 * The API reference lives in docs/api/ (OpenAPI spec, rendered by Redocly). The admin
 * portal links to it. A hand-written copy in a modal drifted from the real API, so it
 * must not come back.
 */
final class ApiReferenceLinkTest extends TestCase
{
    public function testTheAdminPortalHasNoHandWrittenApiGuide(): void
    {
        foreach (glob(PROJECT_ROOT . '/admin/*.php') as $file) {
            $contents = (string)file_get_contents($file);
            $this->assertStringNotContainsString('id="apiguide"', $contents, basename($file));
            $this->assertStringNotContainsString('data-bs-target="#apiguide"', $contents, basename($file));
        }
    }

    public function testTheAdminApiKeyPagesLinkToTheRedoclyReference(): void
    {
        foreach (['pageapikeys.php', 'pageadminapikeys.php'] as $name) {
            $this->assertStringContainsString(
                'href="../docs/api/index.html"',
                (string)file_get_contents(PROJECT_ROOT . '/admin/' . $name),
                "$name must link to the API reference"
            );
        }
    }

    public function testTheReferenceIsBuiltFromTheSpec(): void
    {
        $this->assertFileExists(PROJECT_ROOT . '/docs/api/openapi.yaml');
        $this->assertFileExists(PROJECT_ROOT . '/docs/api/index.html', 'Run npm run docs:build');
    }
}
