<?php

use App\Support\PrivacyPolicy;

it('keeps the backend consent version in sync with the TypeScript policy file', function () {
    $contents = file_get_contents(base_path('resources/js/data/privacyPolicyContent.ts'));

    preg_match("/export const privacyConsentVersion = '([^']+)';/", $contents, $matches);

    expect($matches)->toHaveCount(2);
    expect(PrivacyPolicy::VERSION)->toBe($matches[1]);
});
