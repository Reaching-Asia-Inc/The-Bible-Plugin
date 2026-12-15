<?php

namespace Tests;

/**
 * M4: dependencies' implicitly nullable parameters (deprecated in PHP 8.4)
 * are made explicitly nullable while scoping.
 *
 * @group build
 */
class ScoperPatcherTest extends TestCase
{
    protected function patch( string $code ): string
    {
        require_once dirname( __DIR__ ) . '/scoper.custom.php';
        return bible_plugin_explicit_nullable_patcher( '/vendor/x/File.php', 'CodeZone\\Bible', $code );
    }

    /** @test */
    public function it_registers_the_patcher()
    {
        require_once dirname( __DIR__ ) . '/scoper.custom.php';
        $config = customize_php_scoper_config( [] );

        $this->assertContains( 'bible_plugin_explicit_nullable_patcher', $config['patchers'] );
    }

    /** @test */
    public function it_makes_implicitly_nullable_parameters_explicit()
    {
        $this->assertSame(
            'public function data(?array $data = null)',
            $this->patch( 'public function data(array $data = null)' )
        );
        $this->assertSame(
            'function __construct(int $status, ?string $message = null, ?\\Exception $previous = null, array $headers = [])',
            $this->patch( 'function __construct(int $status, string $message = null, \\Exception $previous = null, array $headers = [])' )
        );
        $this->assertSame(
            'function f(?Foo\\Bar $x = null)',
            $this->patch( 'function f(Foo\\Bar $x = null)' )
        );
    }

    /** @test */
    public function it_leaves_other_parameters_alone()
    {
        foreach ( [
            'function f(?array $a = null)',
            'function f($a = null)',
            'function f(mixed $a = null)',
            'function f(array $a = [])',
            '$x = foo($a, $b = null);',
        ] as $code ) {
            $this->assertSame( $code, $this->patch( $code ) );
        }
    }

    /** @test */
    public function it_stops_options_get_from_double_prefixing_the_default()
    {
        require_once dirname( __DIR__ ) . '/scoper.custom.php';
        $config = customize_php_scoper_config( [] );
        $this->assertContains( 'bible_plugin_options_double_prefix_patcher', $config['patchers'] );

        $code = "        if (\$required && !\$result) {\n            \$this->set(\$key, \$default);\n            return \$default;\n        }";
        $patched = bible_plugin_options_double_prefix_patcher( '/vendor/codezone/wp-support/src/Options/Options.php', 'CodeZone\\Bible', $code );
        $this->assertStringContainsString( '$this->set($key, $default, \\false);', $patched );

        // Other files are left alone.
        $this->assertSame( $code, bible_plugin_options_double_prefix_patcher( '/vendor/x/Options.php', 'CodeZone\\Bible', $code ) );
    }
}
