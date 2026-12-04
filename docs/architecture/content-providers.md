# Platform isolation and dynamic particle content

This document describes how Genesis separates the shared framework from the
CMS platforms, and the content provider system that lets particles show
either **manual content** or **content from the CMS** (Joomla articles,
WordPress posts, Genesis Academy / Blog / Codex posts, or any provider an
extension registers).

For the Bootstrap based rendering engine, see
[Genesis Core architecture](genesis-core.md).

## Contents

- [Framework architecture](#framework-architecture)
- [CMS platform isolation](#cms-platform-isolation)
- [Content provider system](#content-provider-system)
- [Shared content model](#shared-content-model)
- [Particle configuration](#particle-configuration)
- [Joomla content](#joomla-content)
- [Genesis Academy, Blog and Codex](#genesis-academy-blog-and-codex)
- [WordPress content](#wordpress-content)
- [Caching, performance and security](#caching-performance-and-security)
- [Writing a content particle](#writing-a-content-particle)
- [Creating a third-party content provider](#creating-a-third-party-content-provider)
- [Migration and backwards compatibility](#migration-and-backwards-compatibility)
- [Testing and packaging](#testing-and-packaging)
- [Known limitations](#known-limitations)

## Framework architecture

Genesis started as a fork of Gantry 5. The layers are:

| Layer | Location | Contents |
|---|---|---|
| Shared framework | `src/classes/Genesis` | Particle management and rendering, layouts, outlines, Twig, configuration and blueprints, admin controllers, caching, asset management, the content provider interfaces and shared content model |
| Platform adapters | `src/platforms/<platform>/classes/Genesis` | `Framework\Platform`, `Theme`, `Document`, `Page`, `Menu`, ... per CMS, plus CMS specific services (`Genesis\Joomla\*`, `Genesis\WordPress\*`, ...) and content providers |
| Shared engine | `engines/common/genesis-core` | Bootstrap 5 SCSS, shared particles, templates, blueprints |
| Platform engine | `engines/<platform>/genesis-core` | Particles and templates that only make sense on one CMS (Joomla `module`, WordPress `widget`, `contentarray` per CMS) |
| Shared admin | `platforms/common` | Admin templates, form fields, admin JavaScript |
| Platform packaging | `platforms/<platform>` | Installers, CMS extensions (Joomla component, plugins; WordPress plugin; ...) |

Platform adapters extend abstract base classes in `src/classes/Genesis/Framework/Base`.
At runtime `src/RealLoader.php` puts `src/platforms/<GENESIS_PLATFORM>/classes`
first on the PSR-4 path, so `Genesis\Framework\Platform` resolves to the
current CMS's adapter.

## CMS platform isolation

Rules:

1. **Shared code never calls a CMS API.** It calls the platform adapter
   (`$genesis['platform']`, `genesis.platform` in Twig) or a service
   registered by it, such as `genesis.content`.
2. **Capabilities, not platform names.** Shared code asks
   `genesis.platform.has('modules')`, `has('widgets')`, `has('admin_color_mode')`
   instead of comparing `genesis.platform.name`. Features are declared in each
   adapter's `Platform::$features`.
3. **Adapter methods for platform behaviour.** For example
   `Platform::registerContentProviders()`, `Platform::getContentCache()` and
   `Platform::storeUploadedFile()` have neutral defaults in
   `Framework/Base/Platform.php` and are overridden by the adapters that need
   them.
4. **Platform particles live in the platform engine.** `engines/joomla` and
   `engines/wordpress` hold particles that only exist on that CMS. Particle
   blueprints can also declare `dependencies: {platform: joomla}` (string,
   list or map); `Platform::checkDependencies()` now accepts all three forms.
5. **Packaging.** Every distribution receives `src/classes`, its own
   `src/platforms/<platform>`, `engines/common` merged with its own
   `engines/<platform>`, and `platforms/common` merged with its own admin.
   Nothing from another platform is packaged
   (`bin/builder/build-<platform>.xml`; enforced by `PlatformIsolationTest`).

Changes made while introducing content providers:

| Before | After |
|---|---|
| `articlesscroller` branched on `wordpress is defined` / `joomla is defined` and called `wordpress.query_posts()` / `joomla.finder()` | Uses `genesis.content`; the CMS logic lives in the platform providers |
| Icon picker lists exited unless `ABSPATH` (WordPress) was defined, so the icon picker failed on Joomla, Grav and phpBB | Guarded with `GENESIS_PLATFORM`; generator (`bin/generate-icon-libraries.mjs`) updated |
| Admin header showed the dark mode toggle when `platform.name == 'wordpress'` | `genesis.platform.has('admin_color_mode')` |
| `Json\Filepicker` contained a WordPress `WP_Filesystem` branch | `Platform::storeUploadedFile()`, implemented by the WordPress adapter |
| `Html\Export` imported `Joomla\CMS\Version` and wrote `joomla/mysql/custom.sql` itself | Platform exporters add files to `$export['archive']` |
| `checkDependencies('platform: joomla')` always failed for the string form | Fixed |
| phpBB package: engines are merged into `engines/genesis-core`, but the adapter only looked in `engines/phpbb` and `engines/common` | Adapter uses the split paths in development checkouts and `engines/` in packages |

Remaining, intentionally kept: direct-access guards (`ABSPATH || _JEXEC || GRAV_ROOT || IN_PHPBB`)
and platform detection in the loader; `function_exists('wp_*')` fallbacks in
URL helpers; the Grav-only `taxonomy_categories` Twig function; admin
JavaScript that reads `window.GENESIS_PLATFORM` to build AJAX URLs (each CMS
has a different admin router). The shared theme particles that loaded Joomla
articles (`swiper-joomla.html.twig`, `latestnews-joomla.html.twig`, ...) use
`genesis.content` now (see [Theme particles](#theme-particles)); the theme
`popupmodule` and `search` particles still use Joomla module and search APIs.

## Content provider system

All shared classes are in `src/classes/Genesis/Component/Content/Provider`.

| Class | Role |
|---|---|
| `ContentProviderInterface` | A source of content: name, label, group, availability, capabilities, orderings, taxonomies, `query()`, `search()`, `searchTerms()`, cache context and group |
| `AbstractContentProvider` | Defaults for the optional parts |
| `ContentCapability` | Capability names: `items`, `categories`, `subcategories`, `tags`, `authors`, `featured`, `taxonomies`, `fields`, `excerpt`, `fulltext`, `images`, `secondary_image`, `hits`, `pagination` |
| `ContentQuery` | Normalized, validated criteria built from particle settings |
| `ContentItem` | The shared content model |
| `ContentResult` | A page of items plus the total |
| `ContentProviderRegistry` | Registered providers; returns only available ones |
| `ContentCacheInterface` / `NullContentCache` | CMS-native cache adapter / request-local fallback |
| `ContentManager` | The `genesis.content` service: registry, caching, mapping to particle items, manual fallback, migration helpers, admin descriptions |

Registration happens once per request, lazily, the first time a particle or
the admin uses `genesis.content`:

1. `Platform::registerContentProviders($registry)` (platform adapter);
2. inside it, the CMS's own extension API: Joomla event
   `onGenesisContentProviders`, WordPress action `genesis_content_providers`;
3. the Genesis event `content.providers` (for themes:
   `$genesis->fireEvent()` listeners receive `$event['registry']`).

A provider that throws in `isAvailable()` is treated as unavailable; a provider
that throws in `query()` produces an empty result and an `error_log` entry,
never a broken page.

### Admin endpoints

`src/classes/Genesis/Admin/Controller/Json/Content.php`, routed by every
platform's admin router:

| Request | Returns |
|---|---|
| `content` | Providers with capabilities, orderings, taxonomies |
| `content/search?source=&q=&ids=` | Items for the searchable item picker |
| `content/terms?source=&taxonomy=&q=&ids=` | Categories, tags, authors or custom taxonomy terms |

The endpoints run inside the Genesis administration, which the platform
routers only open to template managers.

## Shared content model

`ContentItem` properties:

| Property | Notes |
|---|---|
| `id`, `type`, `provider` | `type` is provider specific: `article`, `post`, `page`, a custom post type |
| `title` | HTML-safe text (escaped like WordPress's `get_the_title()`); print with `|raw` |
| `alias` | |
| `excerpt` | HTML introduction / excerpt (Joomla intro text, Genesis component excerpt or summary, WordPress excerpt) |
| `content` | HTML full text, only loaded when a particle displays it |
| `image`, `secondaryImage` | `{src, alt}`; Joomla intro / full image, Genesis component featured image, WordPress featured image (large / full) |
| `author` | `{id, name, url}` (Joomla honours `created_by_alias`) |
| `categories`, `tags` | `[{id, title, alias, url}]`; the first category is the primary one (`category` in arrays) |
| `published`, `modified` | ISO 8601 |
| `url` | Native SEF URL / permalink |
| `featured` | Featured article / sticky post |
| `fields` | `{name: {label, value}}` custom fields (com_fields, WordPress meta, ACF) |
| `meta` | Provider specific: Joomla `hits`, `language`, `created`; WordPress `comments`, `status`, `protected`, `format`, `terms` (custom taxonomies) |

Provider-specific data goes into `meta` and capabilities, so the model does not
depend on Joomla or WordPress.

## Particle configuration

Content-capable particles import one shared block,
`engines/common/genesis-core/blueprints/content/source.yaml`:

```yaml
    _content:
      import@:
        type: content/source
        context: genesis-blueprints://
```

It adds these settings under the particle's `content` key:

| Setting | Field type | Shown when the source supports |
|---|---|---|
| `content.source` | `content.source`: **Manual Content** plus every available provider | always |
| `content.items` | `content.items`: searchable, asynchronous multi-select | `items` |
| `content.categories`, `content.exclude_categories` | `content.terms` (taxonomy `category`) | `categories` |
| `content.subcategories` | checkbox | `subcategories` |
| `content.tags` | `content.terms` (taxonomy `tag`) | `tags` |
| `content.authors` | `content.terms` (taxonomy `author`) | `authors` |
| `content.featured` | include / exclude / only | `featured` |
| `content.exclude` | `content.items` | `items` |
| `content.orderby` | `content.ordering`: unsupported orderings are disabled per provider | any CMS source |
| `content.ordering`, `content.limit` | direction, maximum (1-100) | any CMS source |
| `content.offset` | number | `pagination` |
| `content.image` | intro / full / none | `images` |
| `content.text`, `content.length` | excerpt / full / none, plain text length | `excerpt` |
| `content.readmore` | read more label | any CMS source |
| `content.fields` | key/value: particle property = custom field name | `fields` |

The particle's own manual list carries
`show_when: {field: content.source, value: manual}`, so it is only shown for
Manual Content.

`show_when` is a generic blueprint option (`platforms/common/templates/forms/field.html.twig`,
`collection/list.html.twig`, `application/fields/show-when.js`):
`{field, value}` shows a field for the listed values, `{field, not}` hides it
for them, and `{capability}` requires the selected content provider to declare
the capability.

Selectize fields accept a `remote` option
(`application/utils/remote-options.js`): options are searched as the user
types and selected ids are resolved to titles when the form opens.

### Particles with a content source

| Particle | Manual list | Mapping |
|---|---|---|
| Articles Scroller | `items` | title, url, image, excerpt, date, primary category |
| Accordion | `items` | title, text |
| Content Carousel | `slides` | title, text, image as background, read more button |
| Content Carousel Pro | `slides` | title, text, image, read more button |
| Dynamic Tabs | `items` | title, primary category as subtitle, text |
| Image Carousel | `items` | image, title, category, text, link |
| Swiper Carousel | `items` | image, title, category, text, read more link |
| Timeline | `items` | published date, title, category, image, text, link |
| Team Carousel | `members` | title as name, primary category as designation, image as portrait, link (social links stay manual) |
| Testimonial Carousel | `items` | title as client name, primary category as designation, image as avatar, text as testimonial, link; rating 5 unless a `rating` custom field is mapped |
| Testimonial Card | (single item) | the first matching item: title as name, category as designation, image as avatar, text as testimonial, link; the manual fields are hidden for CMS sources |

Not given a content source, because they are structural, decorative or need
data a content item does not have: layout and utility particles (position,
spacer, divider, menu, branding, assets, analytics, frameworks, totop,
singlepagenav, logo, copyright, date), single-value widgets (alert, button,
heading, icon, image, progress bars, counters, pricing, maps, video, audio,
SoundCloud, Instagram), and profile style items (person, clients, pricing
lists) whose items are structured people or
company data. Those can still be fed from CMS content later with custom field
mapping, if needed.

### Theme particles

The theme particles in `themes/<theme>/common/particles` that had a
"Content Source: Particle / Joomla" select (Swiper, Latest News, Slideshow,
Block Content, Testimonials, Slider, Showcase, Accordion, Swiper Carousel,
Article / News Tabs, ... in 49 themes) read their CMS items from
`genesis.content`:

- The blueprint imports `content/query`
  (`engines/common/genesis-core/blueprints/content/query.yaml`): the source and
  filter settings of `content/source` without its display options, because
  these particles keep their own display settings (`article.display.*`,
  `joomla.introtext`, `jlink`, ...).
- The template keeps its manual branch and markup. The former Joomla branch
  (`<particle>-joomla.html.twig`, file name kept, now included for every
  platform) gets its items from `genesis.content.articles()`, which returns provider items in the
  shape of the Joomla article objects it printed (`article.title`,
  `article.route`, `article.introtext`, `article.text`,
  `article.images.image_intro`, `article.categories|last`,
  `article.created_by_alias`, ...), so it works with every provider.
  `genesis.content.categories(articles)` lists the distinct categories of the
  items (category filter buttons, category lists).

```twig
{% set particle_content = genesis.content.legacy(particle, {}, {limit: 5, offset: 0, orderby: 'publish_up', ordering: 'ASC'}) %}
...
{% if not genesis.content.isDynamic(particle_content) %}
    {# manual items #}
{% else %}
    {% include '@particles/swiper-joomla.html.twig' %}  {# genesis.content.articles(particle_content, true) #}
{% endif %}
```

`genesis.content.legacy(particle, map, defaults)` keeps saved settings working:

- a particle saved with a content source (`content.source` other than
  manual) uses it;
- a particle saved with the old `source: joomla` keeps showing Joomla articles
  (provider `joomla.articles`) with its old filters: `article.filter.categories`
  is the category filter, `article.filter.articles` the selected items,
  `article.filter.featured`, `article.limit.total` / `start` and
  `article.sort.orderby` / `ordering` the other settings (`publish_up` is
  `published`, `alias` is `title`, a limit of 0 is the maximum). Particles with
  other setting names pass a map (`{categories: 'jcategories', limit:
  'jarticles'}`), and every template passes the defaults of its old blueprint
  for settings that were never saved (for example the fixed "published date,
  ascending, no featured articles" of the accordions);
- anything else (`source: particle`, no source) is Manual Content, unchanged.

The mapping is done on the fly until the particle is saved with a content
source. The admin forms show it: each converted blueprint declares the
arguments its template passes to `legacy()` as `legacy_content`
(`settings` = the map, `defaults`), and `Admin\Particles::upgradeLegacyContent()`
(`ContentManager::upgrade()`) turns saved legacy settings into the content
settings `legacy()` reads, normalized to the field options, and drops the
legacy `source` and mapped settings. The layout, menu and position particle
dialogs, the particle module picker and the particle settings page (an outline
that inherits the legacy settings shows them as inherited values) therefore
show "Joomla: Articles" with the old categories, limit and ordering, and
saving the form stores them as a content source without choosing them again.
`ThemeContentSourceTest` checks that `legacy_content` matches each template
and that the upgraded settings render the same. Particles that are never
opened in a form are stored the same way when their layout is saved or their
outline imported (`LegacyContentMigration`, see
[Particle settings migrations](particle-migrations.md)); until then, and for
settings stored elsewhere (menu items, module positions, particle defaults
never saved), `legacy()` still maps them at render. Where no
`joomla.articles` provider exists (WordPress, Grav, phpBB), a legacy particle
shows its manual items. Legacy Joomla particles are not served from the static
particle cache (`ThemeTrait`); the 14 blueprints that cached only
`source: particle` (`config_matches`) use `caching: static`, which skips CMS
content.

Differences from the old Joomla finder: categories are not expanded to
subcategories unless "Include Subcategories" is set (as before); category
filter buttons and the Pelagia Category List show the categories of the
displayed items instead of every selected (or published) category; dates are
ISO 8601 (converted to the site time zone by the `date` filter); the Cognita
Article Tabs and News Tabs keep one query per tab, with the category IDs of
each tab entered as text (the per-tab category picker needs the particle's
source, which a tab form cannot read), and their "more" buttons still use
Joomla's `com_ajax`.

The platform `contentarray` particles (Joomla Articles, WordPress Posts) keep
their existing settings and templates; they already use the platform finders
with Joomla access checks (`authorised()`) and WordPress `WP_Query`.

## Joomla content

`src/platforms/joomla/classes/Genesis/Joomla/Content/Provider`:

- `AbstractTableProvider`: query builder for com_content-style tables;
- `ArticlesProvider` (`joomla.articles`): com_content;
- `GenesisComponentProvider` (`academy.posts`, `blog.posts`, `codex.posts`);
- `JoomlaContentCache`: Joomla cache adapter.

Supported: articles; categories and subcategories (parent walk, so it works
even when a nested set has not been rebuilt); featured (including the
`featured_up` / `featured_down` window); tags (ids, titles or aliases); authors
and `created_by_alias`; custom fields (com_fields context
`com_content.article`); intro and full text; intro and full images
(`HTMLHelper::cleanImageURL`); publication dates; hits; native routing
(`RouteHelper::getArticleRoute()`, `getCategoryRoute()`, tag routes) through
`Route::_()`.

Visibility for site visitors:

- `state = 1` and inside `publish_up` / `publish_down`;
- item **and** category access in the visitor's authorised view levels;
- category published;
- language is the current language or `*` when the site is multilingual;
- custom fields: field published and accessible; tags: published and
  accessible.

Orderings: published, created, modified, title, ordering (category order,
then article order), hits, id, selected order, random.

## Genesis Academy, Blog and Codex

Determined from the component source (`G:\GitHub\Genesis\Joomla\<family>\com_<family>`):

- The three components are identical apart from their names. Namespace
  `Joomla\Component\<Family>`, element `com_<family>`.
- Items: `#__<family>` with `summary` (intro), `body` (full text), `excerpt`
  (authored excerpt, preferred), `media` JSON (`featured_image`,
  `featured_image_alt`), the usual `state`, `access`, `language`, `featured`,
  `publish_up` / `publish_down`, `hits`.
- Categories: **their own** `#__<family>_categories` table
  (`extension = com_<family>`); the core `#__categories` rows were migrated.
- Tags: **their own** `#__<family>_tags` and `#__<family>_tag_map`
  (`type_alias = com_<family>.post`).
- Featured window: `#__<family>_frontpage`.
- Custom fields: com_fields, context `com_<family>.post`.
- Routes: `Joomla\Component\<Family>\Site\Helper\RouteHelper::getPostRoute()`
  and `getCategoryRoute()`; a plain `index.php?option=com_<family>&view=post`
  URL is used if the helper is missing.

`GenesisComponentProvider` is one class configured per component. It is
registered on Joomla only, and only offered when the component is
installed and enabled and its item and category tables exist. On a site without the
components nothing is shown and nothing fails. WordPress, Grav and phpBB never
load or package it (`PlatformIsolationTest`).

Content plugins of the component's own plugin group are not run on
particle output (the components' loader plugin only imports that group on
their own pages), so shortcodes such as `{video}` in excerpts are shown as
written. Use "Text Length" (plain text) for teaser particles.

## WordPress content

`src/platforms/wordpress/classes/Genesis/WordPress/Content`:

- `PostTypeProvider` (`wordpress.<post_type>`): one provider per public post
  type: posts, pages, and custom post types (`genesis_content_post_types`
  filter);
- `WordPressContentCache`.

Supported: individual and multiple posts; the post type's category taxonomy
(`category`, or its first hierarchical public taxonomy) with
subcategories; its tag taxonomy (`post_tag`, or its first flat public
taxonomy); other public taxonomies as extra filters (`terms`);
authors; sticky posts as "featured"; featured images; excerpts
(`get_the_excerpt()`); full content (`the_content` filters); custom fields
(public post meta, ACF field objects when ACF is active); dates; permalinks.
Orderings: date, modified, title, menu order (when supported), comment count,
id, selected order, random.

Visibility: `WP_Query` with filters enabled; only `publish`, plus `private`
when the user can `read_private_posts` of that type; password-protected posts
are listed with their title and link only; WPML and Polylang filter by the
current language; the `genesis_content_query_args` filter can adjust the
query.

## Caching, performance and security

- **No rendered-HTML reuse.** Particles marked `caching: static` keep their
  production HTML cache only with Manual Content; with a CMS source the
  particle is rendered per request (`ThemeTrait::getContent()`), so content
  changes and the visitor's permissions always apply.
- **One query per result set** for items, plus one each for authors, tags and
  custom fields (Joomla). WordPress primes term, meta and thumbnail caches
  for the whole `WP_Query` result. Full text and custom fields are loaded only
  when the particle shows them.
- **CMS-native caching.** Joomla: the site's cache setting, group = component
  (`com_content`, `com_blog`, ...), which Joomla cleans on save, delete and
  state changes. WordPress: transients keyed with core's posts / terms
  `last_changed` values, so any post, term or meta change produces new keys.
  Random orderings are never cached. Within a request, a repeated query is
  served from memory.
- **Permission and language-aware keys.** Every key includes the provider's
  cache context: Joomla view levels, language, active menu item; WordPress user
  (for logged-in users), locale, WPML / Polylang language, blog id. A visitor
  never receives results cached for a different permission set.
- **SQL safety.** Joomla queries use bound parameters (`whereIn`, `bind`) and
  whitelisted column names; `ContentQuery` casts ids to integers, whitelists the
  direction and bounds the limit; WordPress uses `WP_Query` / `get_terms` /
  `get_users` arguments only.
- **Escaping.** Titles are HTML-safe; URLs and attributes are escaped by the
  particle templates; plain-text excerpts (`content.length > 0`) are stripped
  and escaped.

## Writing a content particle

1. Import the content block and hide the manual list for CMS sources:

```yaml
name: Feature Cards
type: particle
form:
  fields:
    enabled:
      type: input.checkbox
      default: true

    _content:
      import@:
        type: content/source
        context: genesis-blueprints://

    cards:
      type: collection.list
      show_when: {field: content.source, value: manual}
      array: true
      value: title
      fields:
        .title: {type: input.text, label: Title}
        .text: {type: textarea.textarea, label: Text}
        .image: {type: input.imagepicker, label: Image}
        .link: {type: input.text, label: Link}
```

2. Read the items in Twig. Keys of the map are your item properties; values
   are paths into the content item (`title`, `url`, `text`, `plaintext`
   (decoded text without markup, for templates that escape it), `image.src`,
   `image.alt`, `date`, `category.title`, `author.name`, `readmore`,
   `fields.<name>.value`, `meta.hits`, ...). Non-string values are literals.

```twig
{% extends '@genesis-core/partials/particle.html.twig' %}

{% block particle %}
    {% set cards = genesis.content.items(particle.content, particle.cards, {
        title: 'title', text: 'text', image: 'image.src', link: 'url'
    }) %}
    <div class="row g-4">
        {% for card in cards %}
            <div class="col-md-4">
                {% if card.image %}<img class="img-fluid" src="{{ url(card.image)|e }}" alt="">{% endif %}
                <h3>{% if card.link %}<a href="{{ card.link|e }}">{{ card.title|raw }}</a>{% else %}{{ card.title|raw }}{% endif %}</h3>
                {{ card.text|raw }}
            </div>
        {% endfor %}
    </div>
{% endblock %}
```

With Manual Content the manual `cards` are returned unchanged. Each CMS
item also exposes the full model as `card.content_item`. For pagination use
`genesis.content.total(particle.content, particle.cards)` and
`genesis.content.items(..., start)`.

## Creating a third-party content provider

Implement `ContentProviderInterface` (usually by extending
`AbstractContentProvider`), declare capabilities, apply the CMS visibility
rules, and register the provider through the CMS extension API.

```php
use Genesis\Component\Content\Provider\AbstractContentProvider;
use Genesis\Component\Content\Provider\ContentCapability;
use Genesis\Component\Content\Provider\ContentItem;
use Genesis\Component\Content\Provider\ContentQuery;
use Genesis\Component\Content\Provider\ContentResult;

final class EventsProvider extends AbstractContentProvider
{
    protected array $capabilities = [ContentCapability::ITEMS, ContentCapability::IMAGES, ContentCapability::EXCERPT, ContentCapability::PAGINATION];

    public function getName(): string { return 'events.upcoming'; }
    public function getLabel(): string { return 'Upcoming Events'; }
    public function getGroup(): string { return 'Events'; }

    public function isAvailable(): bool
    {
        // Installed, enabled, tables present.
        return true;
    }

    public function getCacheContext(): array
    {
        // Everything that changes what this visitor may see.
        return ['language' => 'en-GB', 'levels' => [1]];
    }

    public function query(ContentQuery $query): ContentResult
    {
        $rows = []; // Query with bound parameters, visibility rules, $query->limit / $query->offset.

        $items = [];
        foreach ($rows as $row) {
            $item = new ContentItem();
            $item->id = (int) $row->id;
            $item->provider = $this->getName();
            $item->type = 'event';
            $item->title = htmlspecialchars($row->title, ENT_QUOTES, 'UTF-8');
            $item->excerpt = $row->summary;
            $item->url = '/events/' . $row->alias;
            $item->published = $this->date($row->start);
            $item->meta = ['venue' => $row->venue];
            $items[] = $item;
        }

        return new ContentResult($items, count($rows), $query->offset, $query->limit);
    }

    public function search(string $term, int $limit = 20, array $ids = []): array
    {
        return []; // [['id' => 1, 'title' => 'Launch party'], ...]
    }
}
```

**Joomla** (system plugin, or a plugin in the `genesis` group):

```php
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Event\Event;
use Joomla\Event\SubscriberInterface;

final class Events extends CMSPlugin implements SubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return ['onGenesisContentProviders' => 'registerProviders'];
    }

    public function registerProviders(Event $event): void
    {
        $event->getArgument('registry')->register(new EventsProvider());
    }
}
```

Use the component name as `getCacheGroup()` so Joomla's own cache cleaning
on save invalidates cached results.

**WordPress** (plugin):

```php
add_action('genesis_content_providers', static function ($registry): void {
    $registry->register(new EventsProvider());
});

// Optional: limit or extend the post types Genesis offers.
add_filter('genesis_content_post_types', static fn (array $types): array => array_diff($types, ['page']));
```

**Theme** (any platform), from the theme's Genesis event subscriber:

```php
$genesis['events']->addListener('content.providers', static function ($event): void {
    $event['registry']->register(new EventsProvider());
});
```

## Migration and backwards compatibility

- **New particles** default to Manual Content. **Existing particles** have
  no `content` settings, so they keep showing their manual items. Particle
  item shapes did not change.
- **Articles Scroller** used `source: platform | manual` with top-level
  `categories`, `articles`, `tags`, `limit`, `orderby`, `ordering`.
  `genesis.content.migrate()` maps those settings on the fly: a particle that
  was showing platform content and has no manual items keeps showing the
  platform's default provider (Joomla Articles, WordPress Posts) with the
  same filters, until it is saved with a content source. No database
  migration is needed.
- **Missing or disabled providers** (component uninstalled, post type
  removed) fall back to the particle's manual items, and the source is no
  longer offered in the admin.
- **Legacy Gantry functionality** removed or isolated here: platform
  branches in shared particles and admin controllers (see
  [CMS platform isolation](#cms-platform-isolation)). The Joomla and WordPress
  `contentarray` particles and the `joomla.finder()` / `wordpress.query_posts()`
  Twig APIs are kept for themes that use them.

## Testing and packaging

Verified on the local sites with temporary test content (removed afterwards):

- Joomla (Nectarion): Articles source shows only published articles inside
  their publish window and public access level (unpublished, scheduled and
  Registered articles hidden); tag filter by title, alias and id; legacy
  Articles Scroller settings migrated; intro image and alt; SEF URLs; manual
  Accordion unchanged.
- Genesis Academy, Blog and Codex (the components' test site, read-only):
  16 of 19 posts visible (archived, unpublished and scheduled hidden, matching
  the database), own categories with subcategories, own tags, authors,
  featured only / excluded, selected items, search.
- WordPress (Nectarion): Posts source hides private, draft and scheduled posts;
  the password-protected post shows its title only; sticky-only plus tag filter;
  custom field mapping; Pages source; manual Accordion unchanged.
- The admin endpoints refuse anonymous requests (Joomla 403, WordPress 400).

Automated:

- `tests/php83/ContentProviderTest.php`: query normalization, registry,
  manual fallback, mapping (paths, literals, text length, images, custom
  field mapping), caching per permission context, random not cached,
  failure handling, legacy migration, admin descriptions, legacy theme
  particle settings (`legacy()`, `upgrade()`) and the Joomla article shape (`articles()`).
- `tests/integration/Particles/ThemeContentSourceTest.php`: every converted
  theme particle shows provider content for legacy Joomla settings (mapped
  filters) and for a content source, and runs no query for Manual Content
  (group `theme-particles`, per theme); the Aeonix Swiper in detail (query,
  titles, links, images, unchanged manual output, fallback without Joomla);
  no shared theme particle calls `joomla.finder('content' | 'category')`;
  `legacy_content` matches each template and the upgraded legacy settings
  render the same.
- `tests/integration/Admin/LegacyContentSourceFormTest.php`: the layout and
  menu particle dialogs and the particle settings page show legacy settings
  as "Joomla: Articles" with the old filters, and saving them keeps the query.
- `tests/php83/PlatformIsolationTest.php`: shared particles do not call CMS
  APIs, shared PHP does not branch on platforms, providers live in their
  platform layer, Academy/Blog/Codex only in the Joomla layer, every
  distribution packages only its own platform, content particles import the
  content block and hide manual items for CMS sources, icon lists load on
  every platform.

Run them with `php bin/test` (PHP 8.3, 8.4 and 8.5; see
`tests/README.md`). Build packages with
`bin/tools/windows/package-build.bat dev` and deploy with the
`*-deploy-builds.bat` scripts.

## Known limitations

- Particle settings are validated by the admin JavaScript and
  `ContentQuery`; there is no per-particle list of required capabilities, so
  every available source is offered to every content particle.
- WordPress password-protected posts show title and link only, even for
  visitors who entered the password, because results are cached.
- The admin form (source list, searchable selectors, `show_when`) was
  checked by tests, by rendering, and by confirming that the endpoints refuse
  anonymous requests. It has not been clicked through in a signed-in
  administrator session. Grav and phpBB only offer Manual Content.
