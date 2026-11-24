<?php

namespace Aisuvro\LaravelDeployActions\Tests\Unit;

use Aisuvro\LaravelDeployActions\Support\ArtisanCommandProbe;
use Aisuvro\LaravelDeployActions\Tests\TestCase;

class ArtisanCommandProbeTest extends TestCase
{
    public function test_it_finds_a_command_the_framework_registers(): void
    {
        $probe = app(ArtisanCommandProbe::class);

        $this->assertTrue($probe->has('migrate'));
        $this->assertTrue($probe->has('cache:clear'));
    }

    public function test_it_does_not_find_an_unknown_command(): void
    {
        $probe = app(ArtisanCommandProbe::class);

        $this->assertFalse($probe->has('there-is-no-such-command'));
    }

    public function test_the_command_map_is_built_once(): void
    {
        $probe = app(ArtisanCommandProbe::class);

        $this->assertSame($probe->names(), $probe->names());
    }
}
