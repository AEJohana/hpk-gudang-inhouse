<?php

namespace Tests\Unit;

use Tests\TestCase;

class SmartSelectIntegrationTest extends TestCase
{
    public function test_smart_select_module_is_registered_in_app_js_turbo_lifecycle(): void
    {
        $modulePath = resource_path('js/components/smart-select.js');
        $appJsPath = resource_path('js/app.js');

        $this->assertFileExists($modulePath);
        $this->assertFileExists($appJsPath);

        $moduleSource = file_get_contents($modulePath);
        $this->assertStringContainsString('export function initSmartSelects', $moduleSource);
        $this->assertStringContainsString('export function cleanupSmartSelects', $moduleSource);
        $this->assertStringContainsString('Tidak ditemukan hasil untuk', $moduleSource);
        $this->assertStringContainsString('data-per-page-select', $moduleSource);
        $this->assertStringContainsString('MutationObserver', $moduleSource);

        $appJs = file_get_contents($appJsPath);
        $this->assertStringContainsString("import { initSmartSelects, cleanupSmartSelects } from './components/smart-select';", $appJs);
        $this->assertStringContainsString('initSmartSelects();', $appJs);
        $this->assertStringContainsString('cleanupSmartSelects();', $appJs);
    }

    public function test_smart_select_styles_and_compiled_vite_assets_are_present_without_hot_file(): void
    {
        $cssPath = resource_path('css/app.css');
        $css = file_get_contents($cssPath);

        foreach ([
            '.hpk-ss-trigger',
            'select.hpk-ss-native',
            '.hpk-ss-panel',
            '.hpk-ss-search-input',
            '.hpk-ss-option',
            '.hpk-ss-highlight',
            '.hpk-ss-empty',
        ] as $selector) {
            $this->assertStringContainsString($selector, $css, "Selector {$selector} wajib ada di resources/css/app.css");
        }

        // Pastikan aset produksi terkompilasi mengandung CSS & JS Smart Select terbaru, dan public/hot tidak aktif
        $manifestPath = public_path('build/manifest.json');
        $this->assertFileExists($manifestPath);
        $this->assertFileDoesNotExist(public_path('hot'));

        $manifest = json_decode((string) file_get_contents($manifestPath), true);
        $this->assertIsArray($manifest);

        $builtCssRel = $manifest['resources/css/app.css']['file'] ?? null;
        $builtJsRel = $manifest['resources/js/app.js']['file'] ?? null;
        $this->assertNotEmpty($builtCssRel);
        $this->assertNotEmpty($builtJsRel);

        $builtCss = (string) file_get_contents(public_path('build/' . $builtCssRel));
        $builtJs = (string) file_get_contents(public_path('build/' . $builtJsRel));

        $this->assertStringContainsString('.hpk-ss-panel', $builtCss);
        $this->assertStringContainsString('.hpk-ss-trigger', $builtCss);
        $this->assertStringContainsString('hpk-ss-panel', $builtJs);
        $this->assertStringContainsString('Tidak ditemukan hasil untuk', $builtJs);
    }

    public function test_micro_pagination_selects_opt_out_of_search_while_business_selects_stay_searchable(): void
    {
        $paginationBlade = (string) file_get_contents(resource_path('views/vendor/pagination/tailwind.blade.php'));
        $this->assertSame(2, substr_count($paginationBlade, 'data-smart-search="false"'));

        $mhIndexBlade = (string) file_get_contents(resource_path('views/work_station_supplies/index.blade.php'));
        $this->assertStringContainsString('name="per_page"', $mhIndexBlade);
        $this->assertStringContainsString('data-smart-search="false"', $mhIndexBlade);

        $compShowBlade = (string) file_get_contents(resource_path('views/master_components/show.blade.php'));
        $this->assertSame(2, substr_count($compShowBlade, 'data-smart-search="false"'));

        // Dropdown bisnis Generator Komponen tetap searchable & dilengkapi placeholder ramah
        $cgCreateBlade = (string) file_get_contents(resource_path('views/component_generators/partials/_create_modal.blade.php'));
        $this->assertStringContainsString('data-smart-placeholder="Cari kategori komponen..."', $cgCreateBlade);
        $this->assertStringContainsString('data-smart-placeholder="Cari tipe sub assembly..."', $cgCreateBlade);
        $this->assertStringNotContainsString('data-smart-search="false"', $cgCreateBlade);
        $this->assertStringNotContainsString('<datalist', $cgCreateBlade);
    }
}
