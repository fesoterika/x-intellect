<?php

namespace Tests\Unit;

use App\Services\ContentBlocks;
use App\Services\TrixEmbeds;
use App\Services\TrixTables;
use PHPUnit\Framework\TestCase;

class ContentBlocksTest extends TestCase
{
    public function test_keeps_headings_and_lists_together_and_moves_their_insertions_after_them(): void
    {
        $image = '<figure><img src="/image.webp"><figcaption>Подпись</figcaption></figure>';
        $body = '<h3 id="intro">До <strong>'.$image.'после</strong></h3>'
            .'<ol><li>Первый [[audio:42]]</li><li>Второй</li></ol>';
        $fixed = (new ContentBlocks)->normalize($body);

        $this->assertSame('<h3 id="intro">До <strong>после</strong></h3>'.$image
            .'<ol><li>Первый </li><li>Второй</li></ol>[[audio:42]]', $fixed);
    }

    public function test_keeps_the_order_and_alignment_of_legacy_figures(): void
    {
        $image = '<figure class="xi-float-left"><img src="/image.webp"></figure>';
        $fixed = (new ContentBlocks)->normalize('<div>Перед'.$image.'После</div>');

        $this->assertSame('<div>Перед</div>'.$image.'<div>После</div>', $fixed);
    }

    public function test_tables_and_iframes_still_round_trip_after_normalization(): void
    {
        $blocks = new ContentBlocks;
        $tables = new TrixTables;
        $embeds = new TrixEmbeds;
        $table = '<table><tr><td>Ячейка</td></tr></table>';
        $embed = '<div class="xi-embed xi-align-center"><iframe src="https://example.test/video"></iframe></div><!--/xi-embed-->';
        $body = '<h2>До '.$tables->embed($table).'после</h2><strong>'.$embed.'</strong>';
        $normalized = $blocks->normalize($body);

        $this->assertSame('<h2>До после</h2>'.$table.$embed, $tables->extract($normalized));
        $this->assertSame($embed, $embeds->extract($embeds->embed($embed)));
        $this->assertSame($normalized, $blocks->normalize($normalized));
    }
}
