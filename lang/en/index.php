<?php

declare(strict_types=1);

return [
    'on_this_page' => 'On this page',
    'search' => [
        'placeholder' => 'Search',
        'label' => 'Search :project',
        'results' => '{1} :count result|[2,*] :count results',
        'empty' => 'No results for “:query”',
        'throttled' => '{1} Too many searches. Try again in a second.|[2,*] Too many searches. Try again in :seconds seconds.',
    ],
    'actions' => [
        'copy' => 'Copy page',
        'copied' => 'Copied',
        'more' => 'More page actions',
        'markdown' => 'View as Markdown',
        'claude' => 'Open in Claude',
        'chatgpt' => 'Open in ChatGPT',
        'prompt' => 'Read :url so I can ask questions about it.',
    ],
    'menu' => 'Menu',
    'tabs' => 'Sections',
    'pager' => 'Pages',
    'previous' => 'Previous',
    'next' => 'Next',
    'details' => 'Details',
    'breadcrumbs' => 'Breadcrumbs',
    'since' => 'Since :version',
    'examples' => [
        'static' => 'Static preview',
    ],
    'props' => [
        'prop' => 'Prop',
        'type' => 'Type',
        'default' => 'Default',
        'description' => 'Description',
    ],
    'callouts' => [
        'note' => 'Note',
        'info' => 'Info',
        'tip' => 'Tip',
        'warning' => 'Warning',
        'danger' => 'Danger',
    ],
    'banner' => [
        'next' => 'You are reading the documentation for an upcoming release.',
        'pre-release' => 'You are reading the documentation for a pre-release.',
        'maintained' => 'You are reading the documentation for an older version.',
        'unmaintained' => 'This version is no longer maintained.',
        'latest' => 'Go to the latest version',
    ],
    'versions' => [
        'label' => 'Version',
        'pre_releases' => 'Pre-releases',
        'latest' => 'Latest',
        'next' => 'Next',
        'unmaintained' => 'Unmaintained',
    ],
];
