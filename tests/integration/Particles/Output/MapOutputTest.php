<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles\Output;

/**
 * Google Map and OpenStreetMap particles: map settings as data attributes,
 * markers (primary and locations), info windows, styles JSON, sizes.
 */
final class MapOutputTest extends ParticleOutputTestCase
{
    use MediaOutputHelpers;

    public const PARTICLES = ['gmap', 'openstreetmap'];

    public function testGmapDefaultsFromTheBlueprint(): void
    {
        $out = $this->renderParticle('gmap');

        $root = $out->one("//div[@id='gmap-1-particle']/div[" . self::hasClass('g-gmap') . ']');
        self::assertSame([
            '--ggmap-height' => '300px', '--ggmap-tablet-height' => '300px', '--ggmap-mobile-height' => '300px',
            '--ggmap-title-size' => '28px', '--ggmap-title-color' => '#222222', '--ggmap-title-margin' => '20px',
            '--ggmap-border-width' => '1px', '--ggmap-border-color' => '#dddddd', '--ggmap-radius' => '0px',
        ], self::cssVars($root->getAttribute('style')));

        $shell = $out->one('//div[@id="g-gmap-gmap-1"]');
        self::assertSame(['g-gmap-shell'], self::classes($shell), 'Border hidden by default.');
        $expected = ['data-api-key' => '', 'data-lat' => '51.497310', 'data-lng' => '-0.135610', 'data-map-type' => 'ROADMAP', 'data-zoom' => '14', 'data-scroll' => 'enable', 'data-controls' => 'enable', 'data-draggable' => 'enable', 'data-keyboard' => 'enable', 'data-fit-bounds' => 'disable', 'data-loading-text' => 'Loading map…'];
        foreach ($expected as $attribute => $value) {
            self::assertSame($value, $shell->getAttribute($attribute), $attribute);
        }
        self::assertSame('Google Map', $out->attr('//div[@class="g-gmap-canvas"]', 'aria-label'));
        self::assertSame('Loading map…', $out->text('//div[@class="g-gmap-status"]'));
        $marker = $out->one('//div[@class="g-gmap-marker"]');
        self::assertSame(['51.497310', '-0.135610'], [$marker->getAttribute('data-lat'), $marker->getAttribute('data-lng')], 'The primary marker is the map center.');
        self::assertFalse($marker->hasAttribute('data-icon'));
        self::assertSame(0, $out->count('//script'), 'No styles JSON by default.');
        self::assertSame(0, $out->count('//h3'));
        self::assertSame(['/assets/common/js/gmap.js'], $out->scripts('footer'));
        self::assertContains('bootstrap.5', $out->frameworks());
    }

    public function testGmapOptionsAndLocations(): void
    {
        [$icon, $iconUrl] = $this->mediaImage('pin.png');
        $out = $this->renderParticle('gmap', [
            'title' => 'Find <b>us</b>', 'heading' => 'h2', 'titlealignment' => 'center', 'class' => 'map',
            'apikey' => 'KEY123', 'latitude' => '40.1', 'longitude' => '-3.2', 'maptype' => 'SATELLITE', 'zoom' => 9,
            'mousescroll' => 'disable', 'controls' => 'disable', 'draggable' => 'disable', 'keyboard' => 'disable', 'fitbounds' => 'enable',
            'border' => 'show', 'height' => 500, 'infowindow' => '<p class="info">Office</p>', 'markericon' => $icon,
            'styles' => '[{"featureType":"all"}]',
            'locations' => [
                ['title' => 'Shop', 'latitude' => '1.5', 'longitude' => '2.5', 'icon' => $icon],
                ['title' => 'Hidden', 'latitude' => '3', 'longitude' => '4', 'disable' => true],
                ['title' => 'No coordinates', 'latitude' => '5'],
                ['title' => 'Depot', 'latitude' => '6', 'longitude' => '7', 'content' => '<em>Depot info</em>'],
            ],
        ]);

        self::assertHasClass('map', $out->first('//div[' . self::hasClass('g-gmap') . ']'));
        $title = $out->one('//h2[' . self::hasClass('g-gmap-title') . ']');
        self::assertHasClass('text-center', $title);
        self::assertSame('us', $out->text('//h2/b'), 'The title accepts HTML by design.');
        self::assertSame('Find us', $out->attr('//div[@class="g-gmap-canvas"]', 'aria-label'), 'The label is the title without tags.');

        $shell = $out->one('//div[@id="g-gmap-gmap-1"]');
        self::assertHasClass('has-map-border', $shell);
        foreach (['data-api-key' => 'KEY123', 'data-lat' => '40.1', 'data-lng' => '-3.2', 'data-map-type' => 'SATELLITE', 'data-zoom' => '9', 'data-scroll' => 'disable', 'data-controls' => 'disable', 'data-draggable' => 'disable', 'data-keyboard' => 'disable', 'data-fit-bounds' => 'enable'] as $attribute => $value) {
            self::assertSame($value, $shell->getAttribute($attribute), $attribute);
        }
        self::assertSame('500px', self::cssVars($out->first('//div[' . self::hasClass('g-gmap') . ']')->getAttribute('style'))['--ggmap-height']);

        $markers = $out->all('//div[@class="g-gmap-marker"]');
        self::assertCount(3, $markers, 'Primary marker, Shop and Depot: disabled and incomplete locations are skipped.');
        self::assertSame($iconUrl, $markers[0]->getAttribute('data-icon'));
        self::assertSame('Office', $out->text('(//div[@class="g-gmap-marker"])[1]//p[@class="info"]'), 'Info windows accept HTML by design.');
        self::assertSame(['1.5', '2.5', $iconUrl], [$markers[1]->getAttribute('data-lat'), $markers[1]->getAttribute('data-lng'), $markers[1]->getAttribute('data-icon')]);
        self::assertSame('Shop', RenderedParticle::normalize($markers[1]->textContent), 'Without content the title is the info window.');
        self::assertSame('Depot info', $out->text('(//div[@class="g-gmap-marker"])[3]//em'));
        self::assertSame('[{"featureType":"all"}]', $out->one('//script[@type="application/json"][@class="g-gmap-styles"]')->textContent);
    }

    public function testGmapStylesJsonCannotCloseItsScriptElement(): void
    {
        $out = $this->renderParticle('gmap', ['styles' => '[{"a":"</script><script>alert(1)</script>"}]']);

        // The payload stays data inside the one JSON script: no executable script element follows it.
        self::assertSame(1, $out->count('//script'), $out->html);
        $json = $out->one('//script[@type="application/json"][@class="g-gmap-styles"]')->textContent;
        self::assertSame([['a' => '</script><script>alert(1)</script>']], json_decode($json, true), 'The JSON stays valid and keeps its value.');
    }

    public function testGmapUnknownHeadingFallsBackToH3(): void
    {
        $out = $this->renderParticle('gmap', ['title' => 'Map', 'heading' => 'h3 onmouseover=alert(1)']);

        self::assertNoInjectedMarkup($out);
        self::assertSame('Map', $out->text('//h3[' . self::hasClass('g-gmap-title') . ']'));
    }

    public function testGmapPayloadsAreEscaped(): void
    {
        $attributes = ['title' => 'Map', 'titlealignment' => self::XSS_ATTR_ONLY, 'markericon' => self::XSS_ATTR_ONLY];
        foreach (['class', 'apikey', 'latitude', 'longitude', 'maptype', 'zoom', 'mousescroll', 'controls', 'draggable', 'keyboard', 'fitbounds', 'titlefont', 'height', 'titlecolor', 'bordercolor'] as $field) {
            $attributes[$field] = self::XSS_ATTR_ONLY;
        }
        $attributes['loadingtext'] = self::XSS_SCRIPT;
        $attributes['errortext'] = self::XSS_ATTR;
        $attributes['locations'] = [['title' => 'L', 'latitude' => self::XSS_ATTR, 'longitude' => self::XSS_ATTR_ONLY, 'icon' => self::XSS_ATTR]];

        $out = $this->renderParticle('gmap', $attributes);

        self::assertNoInjectedMarkup($out);
        $shell = $out->one('//div[' . self::hasClass('g-gmap-shell') . ']');
        self::assertSame(self::XSS_ATTR_ONLY, $shell->getAttribute('data-api-key'));
        self::assertSame(self::XSS_ATTR, $shell->getAttribute('data-error-text'));
        self::assertSame(self::XSS_SCRIPT, $out->text('//div[@class="g-gmap-status"]'));
        self::assertSame(self::XSS_ATTR, $out->attr('(//div[@class="g-gmap-marker"])[2]', 'data-lat'));
    }

    public function testOsmDefaultsFromTheBlueprint(): void
    {
        $out = $this->renderParticle('openstreetmap');

        $root = $out->one("//div[@id='openstreetmap-1-particle']/div[" . self::hasClass('g-osm') . ']');
        foreach (['data-lat' => '51.505', 'data-lng' => '-0.09', 'data-zoom' => '13', 'data-style' => 'standard', 'data-scroll' => 'disable', 'data-dragging' => 'enable'] as $attribute => $value) {
            self::assertSame($value, $root->getAttribute($attribute), $attribute);
        }
        self::assertSame(['--gosm-height' => '400px', '--gosm-tablet-height' => '350px', '--gosm-mobile-height' => '300px', '--gosm-marker' => '#e91e63'], self::cssVars($root->getAttribute('style')));
        self::assertSame(0, $out->count('//button[@class="g-osm-marker"]'));
        self::assertSame(2, $out->count('//div[@class="g-osm-controls"]/button[@data-osm-zoom]'));
        $attribution = $out->one('//a[@class="g-osm-attribution"]');
        self::assertSame('https://www.openstreetmap.org/copyright', $attribution->getAttribute('href'));
        self::assertSame('_blank', $attribution->getAttribute('target'));
        self::assertContains('noopener', explode(' ', $attribution->getAttribute('rel')));
        self::assertTrue($out->one('//div[@class="g-osm-popup"]')->hasAttribute('hidden'));
        self::assertSame(['/assets/common/js/genesis-openstreetmap.js'], $out->scripts('footer'));
    }

    public function testOsmOptionsAndMarkers(): void
    {
        [$icon, $iconUrl] = $this->mediaImage('pin.png');
        $out = $this->renderParticle('openstreetmap', [
            'class' => 'osm', 'latitude' => '48.85', 'longitude' => '2.35', 'zoom' => 5, 'style' => 'topographic',
            'mousescroll' => 'enable', 'dragging' => 'disable', 'zoomcontrols' => 'disable', 'attribution' => 'disable', 'height' => 600, 'markercolor' => '#000000',
            'locations' => [
                ['title' => 'Paris', 'latitude' => '48.85', 'longitude' => '2.35', 'content' => '<strong>Capital</strong>'],
                ['title' => 'Off', 'latitude' => '1', 'longitude' => '1', 'disable' => true],
                ['title' => 'Lyon', 'latitude' => '45.76', 'longitude' => '4.83', 'icon' => $icon],
                ['latitude' => '1'],
            ],
        ]);

        $root = $out->one('//div[' . self::hasClass('g-osm') . ']');
        self::assertHasClass('osm', $root);
        foreach (['data-lat' => '48.85', 'data-zoom' => '5', 'data-style' => 'topographic', 'data-scroll' => 'enable', 'data-dragging' => 'disable'] as $attribute => $value) {
            self::assertSame($value, $root->getAttribute($attribute), $attribute);
        }
        self::assertSame('600px', self::cssVars($root->getAttribute('style'))['--gosm-height']);
        self::assertSame(0, $out->count('//div[@class="g-osm-controls"] | //a[@class="g-osm-attribution"]'));

        $markers = $out->all('//button[@class="g-osm-marker"]');
        self::assertCount(2, $markers);
        self::assertSame(['Paris', 'Lyon'], [$markers[0]->getAttribute('aria-label'), $markers[1]->getAttribute('aria-label')]);
        self::assertSame(1, $out->count('(//button[@class="g-osm-marker"])[1]/i[@class="fa fa-map-marker"]'));
        self::assertSame('Capital', $out->text('(//button[@class="g-osm-marker"])[1]//strong'), 'Popup content accepts HTML by design.');
        self::assertSame($iconUrl, $out->attr('(//button[@class="g-osm-marker"])[2]/img', 'src'));
        self::assertSame('Lyon', $out->text('(//button[@class="g-osm-marker"])[2]//template'), 'Without content the title is the popup.');
    }

    public function testOsmPayloadsAreEscaped(): void
    {
        $attributes = [];
        foreach (['class', 'latitude', 'longitude', 'zoom', 'style', 'mousescroll', 'dragging', 'height', 'markercolor'] as $field) {
            $attributes[$field] = self::XSS_ATTR_ONLY;
        }
        // With content, the (HTML) popup does not show the title.
        $attributes['locations'] = [['title' => self::XSS_ATTR, 'latitude' => self::XSS_ATTR_ONLY, 'longitude' => self::XSS_ATTR, 'icon' => self::XSS_ATTR_ONLY, 'content' => 'Popup']];

        $out = $this->renderParticle('openstreetmap', $attributes);

        self::assertNoInjectedMarkup($out);
        self::assertSame(self::XSS_ATTR, $out->attr('//button[@class="g-osm-marker"]', 'aria-label'));
        self::assertSame(self::XSS_ATTR_ONLY, $out->attr('//div[' . self::hasClass('g-osm') . ']', 'data-style'));
    }

    public function testMapInfoWindowsAcceptHtmlByDesign(): void
    {
        $osm = $this->renderParticle('openstreetmap', ['locations' => [
            ['title' => 'T', 'latitude' => '1', 'longitude' => '2', 'content' => '<b class="popup">P</b>'],
            ['title' => '<b class="fallback">F</b>', 'latitude' => '1', 'longitude' => '2'],
        ]]);
        self::assertRawHtmlField($osm, '//b[@class="popup"]');
        self::assertRawHtmlField($osm, '//template/b[@class="fallback"]', 'Without content, the title is the popup HTML.');
        self::assertSame('<b class="fallback">F</b>', $osm->attr('(//button[@class="g-osm-marker"])[2]', 'aria-label'), 'In the label the title is text.');

        $gmap = $this->renderParticle('gmap', ['infowindow' => '<b class="info">I</b>']);
        self::assertRawHtmlField($gmap, '//b[@class="info"]');
    }

    public function testOutlineOverridesTheDefaultOutline(): void
    {
        $this->configureParticle('gmap', ['latitude' => '10', 'longitude' => '20', 'zoom' => 3]);
        $this->configureParticle('gmap', ['zoom' => 8], 'home');
        $this->configureParticle('openstreetmap', ['style' => 'humanitarian']);

        self::assertSame('3', $this->renderParticle('gmap')->attr('//div[@data-gmap]', 'data-zoom'));
        $outline = $this->renderParticle('gmap', [], 'home');
        self::assertSame(['8', '10', '20'], [$outline->attr('//div[@data-gmap]', 'data-zoom'), $outline->attr('//div[@data-gmap]', 'data-lat'), $outline->attr('//div[@data-gmap]', 'data-lng')]);
        self::assertSame('humanitarian', $this->renderParticle('openstreetmap', [], 'home')->attr('//div[@data-osm]', 'data-style'), 'The outline inherits the default outline.');
    }
}
