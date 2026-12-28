<?php

require_once __DIR__ . '/../vendor/autoload.php';

function sanitizePostContent(string $content): string
{
    static $purifier = null;

    if ($purifier === null) {

        $config = HTMLPurifier_Config::createDefault();

        $config->set('Core.Encoding', 'UTF-8');

        $config->set(
            'HTML.Allowed',
            'p,br,strong,b,em,i,u,s,strike,h1,h2,h3,' .
            'ol,ul,li,blockquote,span[style|class],' .
            'a[href|title],p[class|style],h1[class],' .
            'h2[class],h3[class],li[class]'
        );

        $config->set('CSS.AllowedProperties', [
            'color',
            'background-color',
            'text-align'
        ]);

        $config->set('Attr.AllowedClasses', [
            'ql-align-center',
            'ql-align-right',
            'ql-align-justify',
            'ql-size-small',
            'ql-size-large',
            'ql-size-huge'
        ]);

        $config->set('URI.AllowedSchemes', [
            'http' => true,
            'https' => true,
            'mailto' => true
        ]);

        $config->set('Cache.DefinitionImpl', null);

        $purifier = new HTMLPurifier($config);
    }

    return $purifier->purify($content);
}

function isPostContentEmpty(string $content): bool
{
    $text = html_entity_decode(
        strip_tags($content),
        ENT_QUOTES | ENT_HTML5,
        'UTF-8'
    );

    return preg_match('/[\p{Z}\s\x{200B}\x{FEFF}]*\S/u', 
        preg_replace('/[\p{Z}\s\x{200B}\x{FEFF}]+/u', '', $text)
    ) !== 1;
}