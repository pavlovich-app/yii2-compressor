<?php

namespace compressor\tests;

use compressor\minifiers\CssMinifier;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CssMinifierTest extends TestCase
{

    /**
     * @dataProvider cases
     */
    #[DataProvider('cases')]
    public function testMinify($source, $expected)
    {
        $this->assertSame($expected, CssMinifier::minify($source));
    }

    public static function cases()
    {
        return [
            'spaces' => [".a > .b ,\n .c  .d {\n  color : red ;\n  margin: 0  auto !important;\n}\n", '.a>.b,.c .d{color :red;margin:0 auto!important}'],
            'comments' => ['/* x */.a /* y */ .b{/* z */top:0/* } */}', '.a .b{top:0}'],
            'comment between tokens' => ['.a/**/.b{top:0}', '.a/**/.b{top:0}'],
            'license comment' => ["/*! MIT */\n.a{top:0}", '/*! MIT */ .a{top:0}'],
            'media without space' => ['@media(max-width:767px) {.a{top:0}}', '@media(max-width:767px){.a{top:0}}'],
            'media range' => ['@media (400px <= width <= 700px) and (hover) {.a{top:0}}', '@media (400px <= width <= 700px) and (hover){.a{top:0}}'],
            'supports' => ['@supports (display: grid) { .a { top: 0; } } .b { top: 0 }', '@supports (display:grid){.a{top:0}}.b{top:0}'],
            'container' => ['@container box (min-width: 1px) { .a { top: 0 } }', '@container box (min-width:1px){.a{top:0}}'],
            'layer' => ['@layer a, b; @layer a { .a { top: 0 } }', '@layer a,b;@layer a{.a{top:0}}'],
            'nesting' => ['.a { top: 0; &:hover { top: 1px } & .b { top: 2px } }', '.a{top:0;&:hover{top:1px}& .b{top:2px}}'],
            'variables' => [':root { --a: 1px; --empty: ; } .a { top: var(--a, 2px) }', ':root{--a:1px;--empty:}.a{top:var(--a,2px)}'],
            'block in variable' => ['.a{--x:{top:0};left:0}', '.a{--x:{top:0};left:0}'],
            'calc' => ['.a{width:calc( 100% - (2px + 1px) )}', '.a{width:calc(100% - (2px + 1px))}'],
            'color' => ['.a{color:rgb(0 0 0 / 50%)}', '.a{color:rgb(0 0 0 / 50%)}'],
            'descendant pseudo-class' => ['.a :hover{top:0}', '.a :hover{top:0}'],
            'strings' => [".a{content:\"a  :  /* b */; }\\\" \" 'c  d'}", ".a{content:\"a  :  /* b */; }\\\" \" 'c  d'}"],
            'urls' => ['.a{background:url( data:image/svg+xml;utf8,<svg  a="/*"/> ) no-repeat}', '.a{background:url( data:image/svg+xml;utf8,<svg  a="/*"/> ) no-repeat}'],
            'import' => ['@charset "utf-8"; @import url("a.css") screen;', '@charset "utf-8";@import url("a.css") screen;'],
            'escapes' => ['.\31  a, .md\:b{top:0}', '.\31  a,.md\:b{top:0}'],
            'empty' => ['', ''],
        ];
    }

    /**
     * @dataProvider broken
     */
    #[DataProvider('broken')]
    public function testBrokenSourceIsRejected($source)
    {
        $this->expectException(\RuntimeException::class);
        CssMinifier::minify($source);
    }

    public static function broken()
    {
        return ['comment' => ['.a{top:0} /* x'], 'string' => ['.a{content:"x}']];
    }

}
