<?php

declare(strict_types=1);

/*
 * This file is part of mesamatrix.
 *
 * Copyright (C) 2021 Romain "Creak" Failliot.
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as
 * published by the Free Software Foundation, either version 3 of the
 * License, or (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program.  If not, see <http://www.gnu.org/licenses/>.
 */

namespace Mesamatrix\Tests\Parser;

use Mesamatrix\Parser\Constants;
use Mesamatrix\Parser\Matrix;
use Mesamatrix\Parser\Parser;
use PHPUnit\Framework\Attributes\Depends;
use PHPUnit\Framework\TestCase;

final class ParserTest extends TestCase
{
    public function testCanInstantiate(): Parser
    {
        $parser = new Parser();

        $this->assertInstanceOf('Mesamatrix\Parser\Parser', $parser);

        return $parser;
    }

    #[Depends('testCanInstantiate')]
    public function testCanParseContent(Parser $parser): void
    {
        $commitFilePath = dirname(__DIR__) . '/resources/commits/features.txt';

        $contents = file_get_contents($commitFilePath);
        $this->assertNotFalse($contents);

        $matrix = $parser->parseContent($contents);

        $this->assertInstanceOf('Mesamatrix\Parser\Matrix', $matrix);
    }

    #[Depends('testCanInstantiate')]
    public function testCanParseFile(Parser $parser): Matrix
    {
        $commitFilePath = dirname(__DIR__) . '/resources/commits/features.txt';

        $matrix = $parser->parseFile($commitFilePath);

        $this->assertInstanceOf('Mesamatrix\Parser\Matrix', $matrix);

        return $matrix;
    }

    #[Depends('testCanParseFile')]
    public function testCanSuccessfullyParseFeaturesFile(Matrix $matrix): void
    {
        // All Vulkan, OpenGL, OpenGL ES and Rusticl versions.
        // This can change (but rarely) depending on the contents of features.txt.
        $numApiVersions = 27;

        $this->assertCount($numApiVersions, $matrix->getApiVersions());

        $api = $matrix->getApiVersionByName(Constants::GL_NAME, '4.6');
        $this->assertInstanceOf('Mesamatrix\Parser\ApiVersion', $api);

        $this->assertEquals(Constants::GL_NAME, $api->getName());
        $this->assertEquals('4.6', $api->getVersion());
        $this->assertEquals('GLSL', $api->getGlslName());
        $this->assertEquals('4.60', $api->getGlslVersion());
        $this->assertEquals(11, $api->getNumExtensions());

        $api = $matrix->getApiVersionByName(Constants::GL_OR_ES_EXTRA_NAME, null);
        $this->assertInstanceOf('Mesamatrix\Parser\ApiVersion', $api);
    }

    public function testParsesEglAndVaapiSections(): void
    {
        $header = "Feature                                                 Status\n";
        $separator = "------------------------------------------------------- ------------------------\n";
        $content = $header . $separator . "\n"
            . "EGL extensions                                          Status\n"
            . $separator . "\n"
            . "  EGL_ANDROID_framebuffer_target                        DONE (android)\n"
            . "  EGL_EXT_surface_CTA861_3_metadata                     not started\n\n"
            . "VA-API codec support (decode)                           Status\n"
            . $separator . "\n"
            . "  H.264 high                                            DONE (d3d12, radeonsi/VCE/VCN; n/a: nv50)\n\n"
            . "VA-API codec support (encode)                           Status\n"
            . $separator . "\n"
            . "  AV1 profile0                                          DONE (d3d12, radeonsi)\n"
            . "  AV1 profile2                                          not started (n/a: nv50, r600)\n";

        $matrix = (new Parser())->parseContent($content);

        $egl = $matrix->getApiVersionByName(Constants::EGL_NAME, null);
        $this->assertInstanceOf('Mesamatrix\Parser\ApiVersion', $egl);
        $this->assertSame(2, $egl->getNumExtensions());

        $eglExt = $egl->getExtensionByName('EGL_ANDROID_framebuffer_target');
        $this->assertNotNull($eglExt);
        $this->assertSame(Constants::STATUS_DONE, $eglExt->getStatus());
        $this->assertNull($eglExt->getHint());
        $drivers = array_map(fn ($d) => $d->getName(), $eglExt->getSupportedDrivers());
        $this->assertSame(['android'], $drivers);

        $notStarted = $egl->getExtensionByName('EGL_EXT_surface_CTA861_3_metadata');
        $this->assertNotNull($notStarted);
        $this->assertSame(Constants::STATUS_NOT_STARTED, $notStarted->getStatus());

        $decodeApi = $matrix->getApiVersionByName(Constants::VAAPI_DECODE_NAME, null);
        $this->assertInstanceOf('Mesamatrix\Parser\ApiVersion', $decodeApi);
        $this->assertSame(1, $decodeApi->getNumExtensions());
        $this->assertSame(Constants::VAAPI_ALL_DRIVERS, $decodeApi->getAllApiDrivers());

        $decode = $decodeApi->getExtensionByName('H.264 high');
        $this->assertNotNull($decode);
        $this->assertSame(Constants::STATUS_DONE, $decode->getStatus());
        $drivers = array_map(fn ($d) => $d->getName(), $decode->getSupportedDrivers());
        $this->assertSame(['d3d12', 'radeonsi'], $drivers);
        $radeonsi = $decode->getSupportedDriverByName('radeonsi');
        $this->assertNotNull($radeonsi);
        $this->assertSame('VCE/VCN', $radeonsi->getHint());
        $this->assertSame(['nv50'], $decode->getUnsupportedDrivers());

        $encodeApi = $matrix->getApiVersionByName(Constants::VAAPI_ENCODE_NAME, null);
        $this->assertInstanceOf('Mesamatrix\Parser\ApiVersion', $encodeApi);
        $this->assertSame(2, $encodeApi->getNumExtensions());

        $encode = $encodeApi->getExtensionByName('AV1 profile0');
        $this->assertNotNull($encode);
        $this->assertSame(Constants::STATUS_DONE, $encode->getStatus());
        $drivers = array_map(fn ($d) => $d->getName(), $encode->getSupportedDrivers());
        $this->assertSame(['d3d12', 'radeonsi'], $drivers);

        $missing = $encodeApi->getExtensionByName('AV1 profile2');
        $this->assertNotNull($missing);
        $this->assertSame(Constants::STATUS_NOT_STARTED, $missing->getStatus());
        $this->assertSame([], $missing->getSupportedDrivers());
        $this->assertSame(['nv50', 'r600'], $missing->getUnsupportedDrivers());
    }
}
