<?php

// PrestaShop's coding standard (prestashop/php-dev-tools), as the Addons validator checks it.
// The copied core (vexpay/src/Core) is excluded: it is never edited here.
$config = new PrestaShop\CodingStandards\CsFixer\Config();

/** @var Symfony\Component\Finder\Finder $finder */
$finder = $config->setUsingCache(false)->getFinder();
$finder->in(__DIR__)->exclude(['vendor', 'vexpay/src/Core', 'dist']);

return $config;
