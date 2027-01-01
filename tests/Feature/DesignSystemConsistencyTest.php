<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Guards the shared design layer.
 *
 * The measurement behind this test: views carried 1,505 hardcoded colours and
 * only 83 uses of a shared token, while the same selector names were redefined
 * across views 464 times. Both numbers were invisible until they were counted,
 * and both drift silently afterwards, so they are asserted here rather than left
 * to review.
 */
class DesignSystemConsistencyTest extends TestCase
{
    /** @return list<string> */
    private function sharedStylesheets(): array
    {
        $files = glob(resource_path('css').'/*.css') ?: [];
        $this->assertNotEmpty($files, 'The guard must actually be scanning stylesheets.');

        return $files;
    }

    private function stylesheet(string $name): string
    {
        $path = resource_path("css/{$name}");

        $this->assertFileExists($path);

        return (string) file_get_contents($path);
    }

    public function test_every_css_variable_that_is_used_is_defined(): void
    {
        $defined = [];
        $used = [];

        // Views are scanned for both. A view may legitimately declare a
        // page-scoped token on its own root selector — `--vx-dash-row` is set per
        // card on the dashboard — and counting only stylesheet definitions would
        // report those as dangling references.
        $sources = $this->sharedStylesheets();
        foreach (glob(resource_path('views').'/{,*/,*/*/}*.blade.php', GLOB_BRACE) as $file) {
            $sources[] = $file;
        }

        foreach ($sources as $file) {
            $source = (string) file_get_contents($file);

            preg_match_all('/(--vx-[a-z0-9-]+)\s*:/i', $source, $defines);
            foreach ($defines[1] as $name) {
                $defined[strtolower($name)] = true;
            }

            preg_match_all('/var\(\s*(--vx-[a-z0-9-]+)/i', $source, $references);
            foreach ($references[1] as $name) {
                $used[strtolower($name)] = true;
            }
        }

        // A token referenced but never defined resolves to nothing, which the
        // browser drops silently. That is how `.academic-links a:hover` came to
        // have no hover colour at all.
        $missing = array_values(array_diff(array_keys($used), array_keys($defined)));

        $this->assertSame(
            [],
            $missing,
            "These tokens are used but never defined, so they resolve to nothing:\n".implode("\n", $missing)
        );

        // Dead palette entries are not a rendering fault, but they are how a
        // token set stops describing reality. Kept as a ratchet.
        //
        // Scale tokens are exempt. A spacing or radius scale is meant to be
        // complete, and an unused --vx-space-2 is the token that stops the next
        // author writing a literal 13px.
        $scales = ['--vx-space-', '--vx-radius-'];
        $unused = array_values(array_diff(array_keys($defined), array_keys($used)));
        $roleUnused = array_values(array_filter(
            $unused,
            fn (string $token) => ! collect($scales)->contains(fn (string $scale) => str_starts_with($token, $scale))
        ));
        $budget = 3;

        $this->assertLessThanOrEqual(
            $budget,
            count($roleUnused),
            sprintf(
                "There are %d role tokens defined but never used (budget %d). Remove them or use them:\n%s",
                count($roleUnused),
                $budget,
                implode("\n", $roleUnused)
            )
        );
    }

    public function test_the_shared_layer_carries_no_hardcoded_colours(): void
    {
        // A hex literal is a colour decision, so below the :root block it has to
        // name a role instead. Before this was measured the shared layer held
        // eight different near-white surface fills and three separate dark reds,
        // which is why one badge could look like three different colours.
        //
        // rgba() is deliberately allowed. An alpha overlay on a surface that is
        // already named is derived, not chosen: turning 20 shades of the same
        // white into 20 tokens would be renaming the problem, not fixing it.
        $offenders = [];

        foreach ($this->sharedStylesheets() as $file) {
            $css = (string) file_get_contents($file);
            $name = basename($file);

            $rootEnd = strpos($css, '}');
            $this->assertNotFalse($rootEnd, "{$name} should start with a :root token block.");

            $body = substr($css, $rootEnd + 1);

            foreach (explode("\n", $body) as $index => $line) {
                if (preg_match_all('/#[0-9a-fA-F]{3,8}\b/', $line, $found) > 0) {
                    $offenders[] = sprintf(
                        '%s:%d uses %s instead of a token',
                        $name,
                        $index + 1,
                        implode(', ', array_unique($found[0]))
                    );
                }
            }
        }

        $this->assertSame(
            [],
            $offenders,
            "Shared CSS must reference tokens, not hex literals:\n".implode("\n", $offenders)
        );
    }

    public function test_the_shared_layer_keeps_one_value_per_surface_role(): void
    {
        // The point of the consolidation: a role resolves to exactly one colour.
        // Two different values claiming to be "the muted surface" is the defect
        // that made pages disagree, so the roles are pinned to their palette.
        $css = $this->stylesheet('design-system.css');

        $expected = [
            '--vx-surface' => '#ffffff',
            '--vx-surface-raised' => '#fbfdfc',
            '--vx-surface-faint' => '#fafcfb',
            '--vx-surface-muted' => '#f8faf9',
            '--vx-brand-faint' => '#f4fbf8',
            '--vx-brand-soft' => '#e9f7f1',
            '--vx-danger-soft' => '#fdecec',
            '--vx-warning-soft' => '#fdf3e2',
            '--vx-info-soft' => '#eaf2fb',
        ];

        foreach ($expected as $token => $value) {
            $this->assertSame(
                1,
                preg_match('/'.preg_quote($token, '/').'\s*:\s*('.preg_quote($value, '/').')\s*;/i', $css, $match),
                "{$token} should resolve to {$value}, and only that value."
            );
        }
    }

    public function test_status_text_colours_are_readable_on_the_page_background(): void
    {
        // The fill colours (--vx-warning and friends) are deliberately light and
        // are used as badge backgrounds. The -strong steps are what a status word
        // must use, so those are the ones held to 4.5:1.
        $css = $this->stylesheet('design-system.css');

        $role = function (string $token) use ($css): string {
            $this->assertSame(
                1,
                preg_match('/'.preg_quote($token, '/').'\s*:\s*(#[0-9a-fA-F]{6})\s*;/', $css, $match),
                "{$token} must be defined once as a six-digit hex."
            );

            return $match[1];
        };

        $pairs = [
            '--vx-text' => 'body text',
            '--vx-text-secondary' => 'secondary text',
            '--vx-text-muted' => 'muted text',
            '--vx-text-soft' => 'soft text',
            '--vx-danger-strong' => 'danger',
            '--vx-warning-strong' => 'warning',
            '--vx-info-strong' => 'info',
            '--vx-success-strong' => 'success',
        ];

        foreach ($pairs as $token => $label) {
            $contrast = $this->contrast($role($token), $role('--vx-surface'));

            $this->assertGreaterThanOrEqual(
                4.5,
                $contrast,
                sprintf('%s (%s on --vx-surface) is %.2f:1, which fails the 4.5:1 text threshold.', $label, $token, $contrast)
            );
        }
    }

    public function test_dense_table_layer_is_present_and_driven_by_tokens(): void
    {
        $css = $this->stylesheet('design-system.css');

        // The dense layer is the shared answer to "make the tables more refined",
        // so it has to keep answering for every table rather than being copied
        // into individual views.
        foreach ([
            '.table-container > table thead th',
            'font-variant-numeric',
            'data-density="roomy"',
            'data-density="tight"',
            '.vx-num',
            '.vx-figure',
            '.vx-col-tight',
            '.vx-truncate',
            'aria-sort="ascending"',
        ] as $fragment) {
            $this->assertStringContainsString($fragment, $css, "The dense table layer should provide {$fragment}.");
        }

        // Density must come from the tokens rather than from literal padding, or
        // a table would need its own override to change density.
        $this->assertSame(
            0,
            preg_match('/\.table-container[^{]*\{[^}]*padding:\s*\d+px/i', $css),
            'Table density must come from the --vx-row-* tokens, not from literal padding.'
        );
    }

    public function test_views_do_not_define_the_shared_table_primitives(): void
    {
        // The table vocabulary is shared. A view-level copy of the bare selector
        // is what produced nine definitions of .main-content and eight of
        // .card-header.
        //
        // A qualified selector is not a redefinition and is left alone:
        // `.offering-directory > .table-container` inside a media query is a
        // targeted mobile override, and flagging it would push the codebase
        // toward `!important` instead of toward the shared layer.
        $shared = [
            'table-container',
            'table-primary',
            'table-secondary',
            'table-meta',
            'table-actions',
            'vx-pagination',
            'vx-filter-shell',
            'vx-num',
            'vx-figure',
        ];

        $offenders = [];

        foreach (glob(resource_path('views').'/{,*/,*/*/}*.blade.php', GLOB_BRACE) as $file) {
            $markup = (string) file_get_contents($file);
            if (! preg_match('/(?s)<style>(.*?)<\/style>/', $markup, $match)) {
                continue;
            }

            $relative = str_replace(resource_path('views').'\\', '', $file);

            foreach ($shared as $class) {
                // Negative lookbehind for anything that would make this a
                // descendant or compound selector rather than the bare class.
                $bare = '/(?<![a-z0-9._#>\-\s])\.'.preg_quote($class, '/').'\s*(::?[a-z-]+(\([^)]*\))?)?\s*(,[^{]*)?\{/i';

                if (preg_match_all($bare, $match[1], $hits)) {
                    $offenders[] = sprintf('%s redefines .%s (%d time%s)', $relative, $class, count($hits[0]), count($hits[0]) === 1 ? '' : 's');
                }
            }
        }

        $this->assertSame(
            [],
            $offenders,
            "Views must consume the shared table primitives, not redefine them:\n".implode("\n", $offenders)
        );
    }

    public function test_shared_selector_names_are_defined_once_across_the_portals(): void
    {
        // A selector that appears in more than one view's inline styles is a
        // selector the portals have disagreed about. This reports the current
        // offenders rather than failing on all of them at once, so the count can
        // be driven down with each portal that is converted.
        $offenders = [];
        $budget = 40;

        foreach (glob(resource_path('views').'/{,*/,*/*/}*.blade.php', GLOB_BRACE) as $file) {
            $markup = (string) file_get_contents($file);
            if (! preg_match('/(?s)<style>(.*?)<\/style>/', $markup, $match)) {
                continue;
            }

            $relative = str_replace(resource_path('views').'\\', '', $file);
            $selectors = [];

            foreach (explode('}', preg_replace('/\/\*.*?\*\//s', '', $match[1])) as $rule) {
                $brace = strpos($rule, '{');
                if ($brace === false) {
                    continue;
                }
                $head = trim(substr($rule, 0, $brace));
                if ($head === '' || str_starts_with($head, '@') || str_contains($head, '{')) {
                    continue;
                }
                foreach (explode(',', $head) as $selector) {
                    $selector = trim($selector);
                    if ($selector !== '' && strlen($selector) < 80) {
                        $selectors[$selector][] = $relative;
                    }
                }
            }

            foreach ($selectors as $selector => $files) {
                if (count(array_unique($files)) < 2) {
                    continue;
                }
                $offenders[] = sprintf('%s defined in %d views', $selector, count(array_unique($files)));
            }
        }

        // This is a ratchet, not a purity test. It fails if the count climbs back
        // above the recorded total, and it names the worst offenders so the next
        // conversion has a target list.
        $this->assertLessThanOrEqual(
            $budget,
            count($offenders),
            sprintf(
                "Selectors redefined across views rose above %d (currently %d). Portals must converge on the shared layer.\nTop offenders:\n%s",
                $budget,
                count($offenders),
                implode("\n", array_slice($offenders, 0, 20))
            )
        );
    }

    /**
     * WCAG relative-luminance contrast between two hex colours.
     *
     * The leading `#` has to come off before hexdec: `hexdec('#1')` returns 1,
     * not an error, so leaving it in silently decodes `#18251f` as rgb(1,130,81)
     * and every contrast it reports is wrong.
     */
    private function contrast(string $a, string $b): float
    {
        $luminance = function (string $hex): float {
            $hex = ltrim($hex, '#');
            if (strlen($hex) === 3) {
                $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
            }
            $this->assertSame(6, strlen($hex), "Expected a six-digit hex, got '{$hex}'.");

            $channels = [];
            foreach ([0, 2, 4] as $offset) {
                $value = hexdec(substr($hex, $offset, 2)) / 255;
                $channels[] = $value <= 0.03928
                    ? $value / 12.92
                    : (($value + 0.055) / 1.055) ** 2.4;
            }

            return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
        };

        $lighter = max($luminance($a), $luminance($b));
        $darker = min($luminance($a), $luminance($b));

        return ($lighter + 0.05) / ($darker + 0.05);
    }
}
