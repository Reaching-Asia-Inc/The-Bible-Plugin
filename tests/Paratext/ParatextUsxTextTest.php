<?php

namespace Tests\Paratext;

use CodeZone\Bible\Sources\Paratext\Paratext;
use ReflectionMethod;
use Tests\TestCase;

/**
 * Verse text read from USX: everything between a verse's start and its end
 * (or the next verse), minus notes and headings.
 *
 * @group paratext
 */
class ParatextUsxTextTest extends TestCase
{
    protected function parse( string $usx ): array
    {
        $method = new ReflectionMethod( Paratext::class, 'parse_usx' );
        $method->setAccessible( true );

        return $method->invoke( new Paratext( dirname( __DIR__ ) . '/fixtures/paratext/KJV' ), $usx );
    }

    /** @test */
    public function it_reads_usx_3_verses_around_notes_styling_and_poetry()
    {
        $book = $this->parse( <<<'USX'
<?xml version="1.0" encoding="utf-8"?>
<usx version="3.0">
  <book code="JHN" style="id">Test book</book>
  <para style="h">John</para>
  <chapter number="3" style="c" sid="JHN 3" />
  <para style="s1">A heading that is not scripture</para>
  <para style="p">
    <verse number="15" style="v" sid="JHN 3:15" />Before a footnote<note caller="+" style="f"><char style="ft">Footnote text</char></note> and after it.<verse eid="JHN 3:15" /></para>
  <para style="p">
    <verse number="16" style="v" sid="JHN 3:16" />
    <note caller="-" style="x"><char style="xo">3.16 </char><char style="xt"><ref loc="JHN 3:36">Jon 3.36</ref></char></note> For God so loved the world, <char style="wj">that he gave</char> his Son.<verse eid="JHN 3:16" /></para>
  <para style="s1">Another heading</para>
  <para style="q1">
    <verse number="17" style="v" sid="JHN 3:17" />First poetry line</para>
  <para style="q2">second poetry line.<verse eid="JHN 3:17" /></para>
  <chapter eid="JHN 3" />
</usx>
USX
        );

        $this->assertSame( 'John', $book['name'] );
        $this->assertSame( 'Before a footnote and after it.', $book['chapters'][3][15] );
        $this->assertSame( 'For God so loved the world, that he gave his Son.', $book['chapters'][3][16] );
        $this->assertSame( 'First poetry line second poetry line.', $book['chapters'][3][17] );
    }

    /** @test */
    public function it_reads_usx_2_verses_without_end_milestones()
    {
        $book = $this->parse( <<<'USX'
<?xml version="1.0" encoding="utf-8"?>
<usx version="2.0">
  <book code="MAT" style="id" />
  <chapter number="1" style="c" />
  <para style="p"><verse number="1" style="v" />One.<verse number="2" style="v" />Two<note style="f" caller="+">note</note> continues.</para>
  <para style="s">Heading</para>
  <para style="p"><verse number="3" style="v" />Three.</para>
  <chapter number="2" style="c" />
  <para style="p"><verse number="1" style="v" />Chapter two.</para>
</usx>
USX
        );

        $this->assertSame( [ 1 => 'One.', 2 => 'Two continues.', 3 => 'Three.' ], $book['chapters'][1] );
        $this->assertSame( [ 1 => 'Chapter two.' ], $book['chapters'][2] );
    }

    /** @test */
    public function it_skips_introductions_and_keeps_psalm_titles()
    {
        $book = $this->parse( <<<'USX'
<?xml version="1.0" encoding="utf-8"?>
<usx version="3.0">
  <book code="PSA" style="id" />
  <para style="ip">An introduction paragraph.</para>
  <chapter number="3" style="c" sid="PSA 3" />
  <para style="d"><verse number="1" style="v" sid="PSA 3:1" />A Psalm of David.<verse eid="PSA 3:1" /></para>
  <para style="q1"><verse number="2" style="v" sid="PSA 3:2" />O LORD.<verse eid="PSA 3:2" /></para>
  <chapter eid="PSA 3" />
</usx>
USX
        );

        $this->assertSame( [ 1 => 'A Psalm of David.', 2 => 'O LORD.' ], $book['chapters'][3] );
    }
}
