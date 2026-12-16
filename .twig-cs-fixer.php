<?php

use TwigCsFixer\Config\Config;
use TwigCsFixer\Ruleset\Ruleset;
use TwigCsFixer\Rules\Function\NamedArgumentSeparatorRule;
use TwigCsFixer\Standard\Twig;

$ruleset = new Ruleset();
$ruleset->addStandard(new Twig());
// Keep named arguments compatible with older OpenEMR Twig versions.
$ruleset->removeRule(NamedArgumentSeparatorRule::class);

$config = new Config();
$config->setRuleset($ruleset);
$config->setCacheFile(null);

return $config;
