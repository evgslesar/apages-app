<?php

use App\Services\HtmlMinifierService;

test('the minifier removes comments and formatting line breaks between tags', function () {
    $html = "<div>\n    <!-- tracker note -->\n    <p>Hello</p>\n</div>";

    expect((new HtmlMinifierService)->minify($html))->toBe('<div><p>Hello</p></div>');
});

test('the minifier keeps script, style, and pre content byte for byte', function () {
    $html = "<div>\n<script>\nvar a = 1;\nvar b = '</div>';\n<!-- keep -->\n</script>\n"
        ."<style>\n.p-6 { padding: 1.5rem; }\n</style>\n"
        ."<pre>  spaced\n  text  </pre>\n</div>";

    $minified = (new HtmlMinifierService)->minify($html);

    expect($minified)->toContain("<script>\nvar a = 1;\nvar b = '</div>';\n<!-- keep -->\n</script>")
        ->and($minified)->toContain("<style>\n.p-6 { padding: 1.5rem; }\n</style>")
        ->and($minified)->toContain("<pre>  spaced\n  text  </pre>")
        ->and($minified)->not->toContain('tracker');
});

test('the minifier keeps a single space between inline tags', function () {
    expect((new HtmlMinifierService)->minify('<b>one</b> <i>two</i>'))
        ->toBe('<b>one</b> <i>two</i>');
});

test('the minifier keeps conditional comments', function () {
    $html = '<!--[if lt IE 9]><p>legacy</p><![endif]-->';

    expect((new HtmlMinifierService)->minify($html))->toBe($html);
});
