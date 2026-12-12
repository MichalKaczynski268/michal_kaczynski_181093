<?php

require_once __DIR__ . '/../vendor/autoload.php';

function OczyscHtml(string $html): string
{
    $config = HTMLPurifier_Config::createDefault();
    $config->set('Core.Encoding', 'UTF-8');
    $config->set('Cache.DefinitionImpl', null);
    $config->set('Attr.EnableID', true);
    $config->set('HTML.SafeIframe', true);
    $config->set('URI.SafeIframeRegexp', '%^https://www\.youtube\.com/embed/[A-Za-z0-9_-]{11}(\?[A-Za-z0-9=&_-]*)?$%');
    $config->set('HTML.Allowed',
        '*[class|id],h1,h2,h3,p,br,strong,em,ul,ol,li,a[href|title],img[src|alt|width|height],'
        . 'div,span,section[aria-label|aria-labelledby],article,'
        . 'table,caption,thead,tbody,tr,th[scope],td,'
        . 'iframe[src|width|height|title|allowfullscreen|referrerpolicy]'
    );
    $config->set('HTML.DefinitionID', 'cms-lab7');
    $config->set('HTML.DefinitionRev', 1);

    if ($def = $config->maybeGetRawHTMLDefinition()) {
        $def->addElement('section', 'Block', 'Flow', 'Common');
        $def->addElement('article', 'Block', 'Flow', 'Common');
        $def->addAttribute('section', 'aria-label', 'Text');
        $def->addAttribute('section', 'aria-labelledby', 'Text');
        $def->addAttribute('iframe', 'title', 'Text');
        $def->addAttribute('iframe', 'allowfullscreen', 'Bool#allowfullscreen');
        $def->addAttribute('iframe', 'referrerpolicy', 'Enum#strict-origin-when-cross-origin,no-referrer,origin');
    }

    $purifier = new HTMLPurifier($config);
    return $purifier->purify($html);
}