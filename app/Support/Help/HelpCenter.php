<?php

namespace App\Support\Help;

use App\Models\ClinicStaff;
use App\Services\Rbac\PermissionResolver;

/**
 * Builds the Help Center content a viewer is allowed to read.
 *
 * The text lives in resources/help (one file per manual module, plus
 * faq.php) and is transcribed from the ACMS User Manual. Visibility is
 * never decided here: staff content is matched against the effective
 * permission set from PermissionResolver (role defaults plus per-staff
 * grants and revokes), and patient content against the same APE rule the
 * portal menu uses. Filtering happens server-side, so text for a module the
 * viewer cannot open is never sent to the browser.
 *
 * Content keys:
 * - `permissions` (sections, blocks, FAQ items): any-of; empty or absent
 *   means everyone in the audience.
 * - `apeEligible` (patient content): true shows it only to employees and
 *   student assistants, false only to everyone else.
 * - A `see` block links to another manual section by id and is dropped when
 *   that section is not visible, so a link never points at hidden content.
 */
class HelpCenter
{
    public const AUDIENCE_STAFF = 'staff';

    public const AUDIENCE_PATIENT = 'patient';

    public function __construct(private readonly PermissionResolver $resolver) {}

    /**
     * @return array{manual: list<array<string, mixed>>, faq: list<array<string, mixed>>}
     */
    public function forStaff(?ClinicStaff $staff): array
    {
        $granted = $this->resolver->resolve($staff);

        return $this->build(self::AUDIENCE_STAFF, fn (array $entry) => $this->permits($entry, $granted));
    }

    /**
     * @return array{manual: list<array<string, mixed>>, faq: list<array<string, mixed>>}
     */
    public function forPatient(bool $apeEligible): array
    {
        return $this->build(self::AUDIENCE_PATIENT, function (array $entry) use ($apeEligible) {
            return ! array_key_exists('apeEligible', $entry) || $entry['apeEligible'] === $apeEligible;
        });
    }

    /**
     * @param  callable(array<string, mixed>): bool  $visible
     * @return array{manual: list<array<string, mixed>>, faq: list<array<string, mixed>>}
     */
    private function build(string $audience, callable $visible): array
    {
        $sections = array_values(array_filter($this->manualSections($audience), $visible));
        $visibleIds = array_column($sections, 'id');

        $manual = array_map(fn (array $section) => [
            'id' => $section['id'],
            'title' => $section['title'],
            'blocks' => $this->blocks($section['blocks'], $visible, $visibleIds),
        ], $sections);

        $faq = [];
        foreach ($this->faqCategories($audience) as $category) {
            $items = [];
            foreach ($category['items'] as $item) {
                if (! $visible($item)) {
                    continue;
                }

                $items[] = [
                    'id' => $item['id'],
                    'q' => $item['q'],
                    'blocks' => $this->blocks(
                        $item['blocks'] ?? [['type' => 'p', 'text' => $item['a']]],
                        $visible,
                        $visibleIds,
                    ),
                ];
            }

            if ($items !== []) {
                $faq[] = ['id' => $category['id'], 'title' => $category['title'], 'items' => $items];
            }
        }

        return ['manual' => $manual, 'faq' => $faq];
    }

    /**
     * @param  list<array<string, mixed>>  $blocks
     * @param  list<string>  $visibleIds
     * @return list<array<string, mixed>>
     */
    private function blocks(array $blocks, callable $visible, array $visibleIds): array
    {
        $kept = [];
        foreach ($blocks as $block) {
            if (! $visible($block)) {
                continue;
            }
            if ($block['type'] === 'see' && ! in_array($block['section'], $visibleIds, true)) {
                continue;
            }

            unset($block['permissions'], $block['apeEligible']);
            $kept[] = $block;
        }

        return $kept;
    }

    /**
     * @param  array<string, mixed>  $entry
     * @param  list<string>  $granted
     */
    private function permits(array $entry, array $granted): bool
    {
        $required = $entry['permissions'] ?? [];

        return $required === [] || array_intersect($required, $granted) !== [];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function manualSections(string $audience): array
    {
        $files = glob(resource_path("help/manual/{$audience}/*.php")) ?: [];
        sort($files);

        return array_map(fn (string $file) => require $file, $files);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function faqCategories(string $audience): array
    {
        return (require resource_path('help/faq.php'))[$audience] ?? [];
    }
}
