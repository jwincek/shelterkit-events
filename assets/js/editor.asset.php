<?php
/**
 * Dependency manifest for editor.js.
 *
 * The editor script is hand-written (no build step), so this file provides
 * the dependency list that wp-scripts would otherwise generate. WordPress
 * reads it when registering the block's editorScript from block.json.
 *
 * Its version is the one WordPress puts on the script URL, ahead of
 * block.json's. A literal here went stale once (#25): editor.js changed while
 * this stayed at 2.2.0, so browsers kept the old script. The plugin version
 * changes with every release, and bin/versions.php fails on a literal.
 *
 * @package Shelter_Events
 */

defined( 'ABSPATH' ) || exit;

return array(
	'dependencies' => array(
		'wp-api-fetch',
		'wp-block-editor',
		'wp-blocks',
		'wp-components',
		'wp-element',
		'wp-i18n',
		'wp-server-side-render',
	),
	'version'      => SHELTER_EVENTS_VERSION,
);
