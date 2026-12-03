# Particle settings migrations

Particle settings outlive the blueprints that wrote them. When a particle's settings change
shape (a renamed option, a select replaced by the content source fields), the stored settings
must be converted. Before this mechanism, conversions happened in two places only: at render
(`genesis.content.legacy()` maps old settings on the fly) and in the admin forms
(`Admin\Particles::upgradeLegacyContent()`), so a particle whose dialog was never opened kept
its old settings forever, even after its layout was saved.

Particle settings migrations convert stored settings when they are written: **when a layout is
saved** (`Layout::save()`, every caller: the layout manager, outline create / duplicate / rename /
delete, inheritance updates, the theme installer) and **when outlines are imported** (every
platform's `Framework\Importer`), whether or not a form was opened.

Classes: `src/classes/Genesis/Component/Particle/Migration`.

| Class | Role |
|---|---|
| `ParticleMigrationInterface` | One step: `id()`, `version()`, `particles()` (types or `['*']`), `migrate($type, $settings, $context)` |
| `CallbackParticleMigration` | A step made of a callable, for themes and extensions |
| `ParticleMigrationRegistry` | The registered steps by id and version, and by particle type; `versions()`, `isCurrent()`, `pending()` |
| `ParticleMigrationContext` | Outline, location (`layout` / `defaults`) and the settings a particle inherits (loaded only when a step asks) |
| `ParticleMigrator` | The `particle_migrations` service: `migrateLayout()`, `migrate()`, `migrateOutlines()` |
| `LegacyContentMigration` | `genesis.legacy_content` v1: "Content Source: Joomla" settings to a content source |

## Versions and the layout marker

A migration chain is identified by an id (`genesis.legacy_content`, `mytheme.slider`); its steps
have versions 1, 2, ... and run in order. A layout records, per chain, the latest version applied
to its particles in the `migrations` key of `layout.yaml`:

```yaml
version: 3
preset: { name: default, ... }
layout: { ... }
content: { ... }
migrations:
  genesis.legacy_content: 1
```

`Layout::save()` calls `ParticleMigrator::migrateLayout()` first:

- **Current marker** (every registered chain at its latest version): nothing is processed, the
  layout is saved exactly as without migrations.
- **Otherwise** every particle item (also positions, atoms and offcanvas items; not the items
  whose attributes are inherited from another outline, which are not stored in the layout) gets
  the steps of the chains whose version is above the marker and that apply to its type. A step
  returns the same array when it has nothing to do, so particles nothing applies to are left
  untouched (their attributes object is not even rebuilt). Then the marker is set to the
  registered versions.
- Markers of chains that are no longer registered (a theme that was removed) are kept.
- A step that throws is logged (`error_log`, and the debugger in debug mode); the particle keeps
  its settings for that chain, the other chains run, the save goes on, and the failed chain is
  not marked as applied, so it is retried on the next save.

The marker is not part of the layout data the admin posts: layouts posted by the layout manager
are always checked (they may come from an editor opened before a migration existed), which costs
one pass over the particles.

Steps must be idempotent: running them on migrated settings changes nothing (settings can come
back without a marker, from an archive or an older copy).

## Imported outlines

`ParticleMigrator::migrateOutlines($outlines)` runs after the outline files of an archive were
written (shared, WordPress, Grav and Joomla importers, and Grav's `Importer::outlines()`):

1. the layout of each imported outline: loaded, migrated, and saved (with its index) **only when a
   particle changed**; layouts that need nothing keep their bytes;
2. then the particle defaults (`<outline>/particles/<type>.yaml`) of each outline, the base
   outline last. A file is rewritten only when its settings changed.

Layouts first and the base outline's defaults last: each migration sees the settings it inherits
as they were imported (a migrated parent would otherwise hide the legacy settings its children
override). Particle defaults have no marker; they are only migrated on import (the settings page
form upgrades them when it is opened).

## The legacy content migration

`LegacyContentMigration` (`genesis.legacy_content`, version 1) applies `ContentManager::upgrade()`,
the conversion the admin forms use, to particles whose blueprint declares `legacy_content` (the
137 converted theme particles; see [content providers](content-providers.md#theme-particles)):

- `source: joomla` and the mapped Joomla article filters become `content: {source:
  joomla.articles, categories, featured, limit, offset, orderby, ordering, ...}`, normalized to the
  field options; the legacy `source` and mapped settings are removed; every other setting (manual
  items, classes, titles...) is kept;
- only settings that **hold** a legacy setting themselves are changed. A layout particle that only
  inherits `source: joomla` from the particle defaults keeps following them; one that overrides a
  legacy filter (for example `article.limit.total`) is stored with the inherited legacy settings
  merged (`ParticleMigrationContext::inherited()`: the outline's particle defaults, base outline
  included), as the form would save it;
- `source: particle` (manual), particles that already have a content source, and particles
  without `legacy_content` are unchanged.

`genesis.content.legacy()` stays in the templates as the render-time fallback for settings that
were not migrated yet: layouts not saved since, menu item particles, module position particles and
particle defaults that were never saved or imported.

## Registering migrations (themes, extensions)

Listen to the Genesis event `particles.migrations` and register steps on `$event['registry']`:

```php
use Genesis\Component\Particle\Migration\CallbackParticleMigration;

$genesis['events']->addListener('particles.migrations', static function ($event): void {
    $event['registry']->register(new CallbackParticleMigration('mytheme.slider', 1, ['slider'],
        static function (string $type, array $settings): array {
            if (isset($settings['speed'])) {
                $settings['animation'] = ['duration' => ((int) $settings['speed']) / 1000];
                unset($settings['speed']);
            }

            return $settings; // the same array when nothing applies
        }));
});
```

Rules: ids use letters, digits, `.`, `_`, `-`, and are namespaced by the owner (`genesis.*` is
reserved); versions start at 1; a step (id, version) is registered once; particle types are
particle names or `*`. Adding version 2 of a chain later runs only version 2 on layouts already at
version 1. Implement `ParticleMigrationInterface` directly when a step needs services (the
constructor receives what it needs; the context gives the outline and the inherited settings).
The registry is built once per request, the first time a layout is saved: register listeners when
the theme or extension boots.

Unknown particles (no blueprint, a disabled extension) are untouched unless a registered step
targets them.

## Tests

`tests/integration/Component/Particle/ParticleMigrationTest.php`: an unopened legacy particle
saved with its layout (same query as before, other settings and manual items kept, marker
written); particles saved through their form, with a content source or manual content unchanged;
twice = once (no marker, same file); current layouts not processed and written byte for byte;
unknown particles untouched and a third-party chain applied in version order; a new step runs
once; a failing step leaves the particle and is retried; particles inheriting the legacy source
from the particle defaults; particles inherited from another outline (render-time fallback until
the base outline is saved); the import path (layout, particle defaults, an outline overriding the
base outline's legacy filters, files without legacy settings keep their bytes); the registry and
the migration on their own. `tests/integration/Admin/LegacyContentSourceFormTest.php`: the layout
manager saves an unopened legacy particle as a content source.
