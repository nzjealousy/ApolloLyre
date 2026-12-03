<?php // Common <head> tags for the app and login pages. Expects $title. ?>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($title) ?> | Apollo Lyre</title>
  <link rel="stylesheet" href="style.css?v=<?= filemtime(__DIR__ . '/../style.css') ?>">
  <script src="script.js?v=<?= filemtime(__DIR__ . '/../script.js') ?>" defer></script>
