<?php
// Hand-written fixture in the shape of a legacy custom_config.php.
/* Only plain option assignments are allowed. */

$options->enabled = true;
$options->debug = 'admin';
$options->default_entries = 7;
$options->max_entries = 12;
$options->content = 'user';
$options->summary = false;
$options->links = "footnotes";
$options->exclude_items_on_fail = true;
$options->message_to_prepend = 'Via <b>FTR</b>: it\'s here';
$options->error_message = "[no content]\n";
$options->cache = true;
$options->cache_time = 10;
$options->key_required = false;
$options->allowed_urls = array();
$options->blocked_urls = array('example.org', 'bad.example.net',);
$options->api_keys = [1 => 'first-key', 2 => 'second-key'];
$options->admin_credentials = array('username' => 'boss', 'password' => 'hunter2');
$options->cors = true;
