<?php

use App\Modules\Catalog\Support\DescriptionHtml;

it('prints sanitised HTML and keeps the line breaks of plain text', function (): void {
    expect(DescriptionHtml::render('<p onclick="x">a<img src=x onerror=alert(1)></p><script>b</script>'))->toBe('<p>a<img></p>')
        ->and(DescriptionHtml::render("Size < 6 & more\nline &amp; two"))->toBe('<p>Size &lt; 6 &amp; more<br>line &amp; two</p>')
        ->and(DescriptionHtml::render(null))->toBe('');
});

it('treats an emptied editor as empty and keeps images and tables', function (): void {
    $media = '<p><img src="https://x.test/a.png"></p><table><tr><td colspan="2">1</td></tr></table>';

    expect(DescriptionHtml::fromInput('<p><br></p>'))->toBeNull()
        ->and(DescriptionHtml::fromInput('<p>&nbsp;</p>'))->toBeNull()
        ->and(DescriptionHtml::fromInput($media))->toBe($media)
        ->and(DescriptionHtml::fromInput('<p><img src="https://x.test/a.png"></p>'))->not->toBeNull()
        ->and(DescriptionHtml::fromInput(['x']))->toBe(['x']);
});

it('gives readable plain text', function (): void {
    expect(DescriptionHtml::plain('<p>A &amp; B</p><ul><li>c</li><li>d</li></ul>'))->toBe("A & B\nc\nd")
        ->and(DescriptionHtml::plain("<p>a<br>\r\nb</p>\n<p>&nbsp;</p>"))->toBe("a\nb")
        ->and(DescriptionHtml::plain("a\nb"))->toBe("a\nb");
});
