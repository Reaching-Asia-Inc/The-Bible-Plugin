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
}
