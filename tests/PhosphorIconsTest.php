<?php

namespace Filafly\Icons\Phosphor\Tests;

use BladeUI\Icons\Factory;
use Filafly\Icons\Phosphor\Enums\Phosphor;
use Filafly\Icons\Phosphor\Enums\PhosphorStyle;
use Filafly\Icons\Phosphor\PhosphorIcons;
use Filament\Facades\Filament;
use Filament\Panel;
use Filament\Support\Enums\IconSize;
use Filament\Support\Facades\FilamentIcon;
use Filament\Support\Icons\IconManager;
use Filament\Tables\View\TablesIconAlias;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;

class PhosphorIconsTest extends TestCase
{
    private const STYLE_SUFFIXES = ['-bold', '-duotone', '-fill', '-light', '-thin'];

    /**
     * Every alias Filament defines in its *IconAlias classes, read from the installed version.
     *
     * @return array<string, string> constant => alias
     */
    public static function filamentAliases(): array
    {
        $aliases = [];

        foreach (glob(dirname(__DIR__).'/vendor/filament/*/src/View/*IconAlias.php') as $file) {
            preg_match('/^namespace\s+([^;]+);/m', file_get_contents($file), $matches);
            $class = $matches[1].'\\'.basename($file, '.php');

            foreach ((new ReflectionClass($class))->getConstants() as $name => $alias) {
                $aliases[class_basename($class).'::'.$name] = $alias;
            }
        }

        return $aliases;
    }

    /**
     * Filament's own alias normalization, or the alias unchanged on 4.0 and 4.1,
     * which have no normalizeAlias() and no renamed keys.
     */
    private static function normalize(string $alias): string
    {
        return method_exists(IconManager::class, 'normalizeAlias')
            ? IconManager::normalizeAlias($alias)
            : $alias;
    }

    /** @return array<string, Phosphor> */
    private function iconMap(): array
    {
        $property = (new ReflectionClass(PhosphorIcons::class))->getProperty('iconMap');

        return $property->getValue(new PhosphorIcons);
    }

    public function test_it_finds_filaments_alias_classes(): void
    {
        // Filament 4.0 defines 141; later releases add more.
        $this->assertGreaterThan(100, count(self::filamentAliases()));
    }

    public function test_every_filament_alias_is_mapped(): void
    {
        $mapped = array_map(self::normalize(...), array_keys($this->iconMap()));

        $missing = array_filter(
            self::filamentAliases(),
            fn (string $alias): bool => ! in_array(self::normalize($alias), $mapped, true),
        );

        $this->assertSame([], $missing, 'Filament aliases with no Phosphor icon: '.implode(', ', array_keys($missing)));
    }

    public function test_icons_are_mapped_to_their_regular_version(): void
    {
        foreach ($this->iconMap() as $alias => $icon) {
            $this->assertInstanceOf(Phosphor::class, $icon, "{$alias} is not mapped to a Phosphor case");

            foreach (self::STYLE_SUFFIXES as $suffix) {
                $this->assertFalse(str_ends_with($icon->value, $suffix), "{$alias} is mapped to a {$suffix} icon");
            }
        }
    }

    public function test_every_enum_case_has_an_svg_in_blade_phosphor_icons(): void
    {
        $factory = app(Factory::class);
        $missing = [];

        foreach (Phosphor::cases() as $case) {
            try {
                $factory->svg($case->getIconForSize(IconSize::Medium));
            } catch (\Throwable) {
                $missing[] = $case->value;
            }
        }

        $this->assertSame([], $missing, 'Enum cases with no SVG: '.implode(', ', $missing));
    }

    public function test_enum_cases_resolve_to_the_phosphor_blade_prefix(): void
    {
        $this->assertSame('phosphor-trash', Phosphor::Trash->getIconForSize(IconSize::Small));
        $this->assertSame('phosphor-trash-fill', Phosphor::TrashFill->getIconForSize(IconSize::Large));
    }

    public function test_registering_replaces_filaments_icons_with_regular_icons(): void
    {
        PhosphorIcons::make()->registerIcons();

        $this->assertSame('phosphor-magnifying-glass', FilamentIcon::resolve('panels::global-search.field'));
        $this->assertSame('phosphor-trash', FilamentIcon::resolve('actions::delete-action'));
        $this->assertSame('phosphor-translate', FilamentIcon::resolve(TablesIconAlias::FILTERS_QUERY_BUILDER_CONSTRAINTS_TEXT));

        foreach (self::filamentAliases() as $constant => $alias) {
            $this->assertNotNull(FilamentIcon::resolve($alias), "{$constant} resolves to nothing");
            $this->assertStringStartsWith('phosphor-', FilamentIcon::resolve($alias), "{$constant} is not a Phosphor icon");
        }
    }

    #[DataProvider('styles')]
    public function test_a_style_switches_every_icon_that_has_that_version(string $style): void
    {
        PhosphorIcons::make()->style($style)->registerIcons();

        $this->assertSame("phosphor-house-{$style}", FilamentIcon::resolve('panels::pages.dashboard.navigation-item'));

        foreach ($this->iconMap() as $alias => $icon) {
            $styled = Phosphor::tryFrom("{$icon->value}-{$style}");

            $this->assertNotNull($styled, "{$icon->value} has no {$style} version");
            $this->assertSame("phosphor-{$styled->value}", FilamentIcon::resolve($alias), "{$alias} did not switch to {$style}");
        }
    }

    public static function styles(): array
    {
        return array_map(fn (string $style): array => [$style], array_combine(
            ['bold', 'duotone', 'fill', 'light', 'thin'],
            ['bold', 'duotone', 'fill', 'light', 'thin'],
        ));
    }

    public function test_style_can_be_overridden_per_alias_and_per_icon_without_a_global_style(): void
    {
        PhosphorIcons::make()
            ->overrideStyleForAlias('actions::delete-action', PhosphorStyle::Fill)
            ->overrideStyleForIcon(Phosphor::MagnifyingGlass, 'bold')
            ->registerIcons();

        $this->assertSame('phosphor-trash-fill', FilamentIcon::resolve('actions::delete-action'));
        $this->assertSame('phosphor-trash', FilamentIcon::resolve('actions::force-delete-action'));
        $this->assertSame('phosphor-magnifying-glass-bold', FilamentIcon::resolve('tables::search-field'));
        $this->assertSame('phosphor-house', FilamentIcon::resolve('panels::pages.dashboard.navigation-item'));
    }

    public function test_aliases_and_icons_can_be_overridden(): void
    {
        PhosphorIcons::make()
            ->overrideAlias('actions::delete-action', Phosphor::Eraser)
            ->overrideIcons([Phosphor::MagnifyingGlass->value => Phosphor::Binoculars])
            ->registerIcons();

        $this->assertSame('phosphor-eraser', FilamentIcon::resolve('actions::delete-action'));
        $this->assertSame('phosphor-trash', FilamentIcon::resolve('actions::force-delete-action'));
        $this->assertSame('phosphor-binoculars', FilamentIcon::resolve('tables::search-field'));
    }

    public function test_unknown_styles_are_rejected(): void
    {
        $this->assertSame(['regular', 'bold', 'duotone', 'fill', 'light', 'thin'], PhosphorIcons::make()->getAvailableStyleNames());

        $this->expectException(InvalidArgumentException::class);

        PhosphorIcons::make()->style('outline');
    }

    public function test_the_plugin_registers_icons_when_a_panel_boots(): void
    {
        $panel = Panel::make()->id('admin')->default()->plugin(PhosphorIcons::make()->fill());
        Filament::registerPanel($panel);

        $panel->boot();

        $this->assertSame('phosphor-house-fill', FilamentIcon::resolve('panels::pages.dashboard.navigation-item'));
    }
}
