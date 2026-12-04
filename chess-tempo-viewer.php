<?php

/*
Plugin Name: Chess Tempo Viewer
Plugin URI: https://wordpress.org/plugins/chesstempoviewer/
Description: Integrates the Chess Tempo Viewer into WordPress
Version: 1.0.0
Author: Markus Liebelt
Author URI: https://profiles.wordpress.org/mliebelt
License: GPLv2 or later
*/

// Allow upload of pgn files.
function allow_pgn_uploads($mimes) {
    // Add support for `.pgn` files
    $mimes['pgn'] = 'text/plain';
    return $mimes;
}
add_filter('upload_mimes', 'allow_pgn_uploads');

// Enqueue scripts and styles for the frontend.
function pgnviewer_enqueue_assets() {
    $loc = get_locale();

    // Enqueue scripts
    wp_enqueue_script('pgnlocale', "https://chesstempo.com/locale/$loc/LC_MESSAGES/ct.json", [], null, true);
    wp_enqueue_script('pgnviewer', 'https://c1a.chesstempo.com/pgnviewer/v2.5/pgnviewerext.bundle.vers1.js', [], null, true);

    // Enqueue styles
    wp_enqueue_style('pgnviewer-css', 'https://c2a.chesstempo.com/pgnviewer/v2.5/pgnviewerext.vers1.css', [], null);
    wp_enqueue_style('pgnviewer-fonts', 'https://c1a.chesstempo.com/fonts/MaterialIcons-Regular.woff2', [], null);
    wp_enqueue_style('pgnviewer-figurine', 'https://c1a.chesstempo.com/fonts/chessalphanew-webfont.woff', [], null);
    wp_enqueue_style(
        'chess-viewer-block-style',
        plugins_url('css/chess_viewer_styles.css', __FILE__), [], '1.0.0');
}
add_action('wp_enqueue_scripts', 'pgnviewer_enqueue_assets');

// Keep wptexturize away from the PGN. The shortcode block and the PGN block are rendered
// before wptexturize runs on the_content, so it would turn the quotes of the PGN tags
// (e.g. [Event "..."]) into curly quotes, and the viewer could not parse the tags anymore.
function chess_tempo_no_texturize_tags($tags) {
    $tags[] = 'ct-pgn-viewer';
    return $tags;
}
add_filter('no_texturize_tags', 'chess_tempo_no_texturize_tags');

// Main shortcode handler for [ctpgn]
function chess_tempo_viewer_shortcode($attributes, $content = null) {
    $attributes = shortcode_atts(
        [
            'id'          => 'demo',
            'pieceset'    => 'leipzig',
            'boardsize'   => '500px',
            'movesformat' => 'default',
            'layout'      => 'top',
            'movelistposition' => 'right',
            'moveliststyle' => 'indented', // possible: indented/twocolumn
            'pgnfile' => 'false',
            'fen'         => '',
        ],
        $attributes,
        'ctpgn'
    );

    // Clean and prepare PGN content
    $cleaned_content = cleanup_pgn($content); // Uses the improved `cleanup_pgn` from before.

    // Escape the content properly for safe output (no WordPress transformations)
    $cleaned_content = htmlspecialchars($cleaned_content, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8');

    // Construct the viewer element
    return sprintf(
        '<ct-pgn-viewer id="%s" board-pieceStyle="%s" board-size="%s" layout="%s" move-list-position="%s" move-list-moveListStyle="%s" has-url="%s" board-fen="%s">%s</ct-pgn-viewer>',
        esc_attr($attributes['id']),
        esc_attr($attributes['pieceset']),
        esc_attr($attributes['boardsize']),
        esc_attr($attributes['layout']),
        esc_attr($attributes['movelistposition']),
        esc_attr($attributes['moveliststyle']),
        esc_attr($attributes['pgnfile']),
        esc_attr($attributes['fen']),
        $cleaned_content // Insert PGN unaltered (HTML-escaped manually)
    );
}
add_shortcode('ctpgn', 'chess_tempo_viewer_shortcode');

// Clean up PGN content to avoid format issues
function cleanup_pgn($content) {
    // Remove any unwanted HTML tags accidentally injected (e.g., by wpautop)
    $content = wp_strip_all_tags($content);
    // Replace smart quotes (left, right) with standard ASCII quotes
    // Search and replacement arrays must have the same length, otherwise
    // str_replace() replaces the surplus search strings with an empty string.
    $smart_quotes = [
        '“', '”', '‘', '’', // Smart quotes
        '&#8220;', '&#8221;', '&#8216;', '&#8217;', // HTML-encoded smart quotes
        '&#8243;', '&#8242;', // HTML-encoded double / single prime (wptexturize)
    ];
    $standard_quotes = [
        '"', '"', "'", "'",
        '"', '"', "'", "'",
        '"', "'",
    ];
    $content = str_replace($smart_quotes, $standard_quotes, $content);
    // Normalize ellipsis
    $content = str_replace(["…", '&#8230;'], '..', $content);

    // Normalize line breaks (convert to spaces)
    $content = preg_replace('/[\r\n]+/', ' ', $content);

    // Reduce multiple spaces to a single space
    $content = preg_replace('/\s+/', ' ', $content);

    // Trim the final cleaned content
    return trim($content);
}

add_action('enqueue_block_editor_assets', function () {
    wp_enqueue_script('wp-blocks');
    wp_enqueue_script('wp-element');
    wp_enqueue_script('wp-editor');
});


function chess_tempo_register_block() {
    wp_register_script(
        'chess-tempo-block',
        plugins_url('build/index.js', __FILE__), // Path to your custom block script
        ['wp-blocks', 'wp-element', 'wp-editor'], // Block dependencies
        null,
        true
    );

    register_block_type('chess-tempo/viewer', [
        'editor_script' => 'chess-tempo-block', // Enqueue the JavaScript
        'render_callback' => 'chess_tempo_render_block', // Server-rendered PGN
    ]);
}
add_action('init', 'chess_tempo_register_block');

// Add styles for the Gutenberg editor
function chess_tempo_enqueue_editor_styles() {
    wp_enqueue_style(
        'chess-viewer-editor-style',
        plugins_url('css/chess_viewer_styles.css', __FILE__), [], // No dependencies
        '1.0.0' // Version
    );
}
add_action('enqueue_block_editor_assets', 'chess_tempo_enqueue_editor_styles');

// Callback to server-render (PHP side rendering)
function chess_tempo_render_block($attributes) {
    $pgn_content = isset($attributes['pgn']) ? cleanup_pgn($attributes['pgn']) : '';
    $pieceset = isset($attributes['pieceset']) ? $attributes['pieceset'] : 'merida-gradient';
    $boardsize = isset($attributes['boardsize']) ? $attributes['boardsize'] : '500px';
    $movelistposition = isset($attributes['movelistposition']) ? $attributes['movelistposition'] : 'right';
    $moveliststyle = isset($attributes['moveliststyle']) ? $attributes['moveliststyle'] : 'indented';
    $pgnfile = !empty($attributes['pgnfile']) ? 'true' : 'false'; // Convert truthy to 'true/false'
    $fen = isset($attributes['fen']) ? $attributes['fen'] : '';
    $id = isset($attributes['id']) ? $attributes['id'] : 'demo';

    return sprintf(
        '<ct-pgn-viewer id="%s" board-pieceStyle="%s" board-size="%s" move-list-position="%s" move-list-moveListStyle="%s" has-url="%s" board-fen="%s" move-list-resizable="true">%s</ct-pgn-viewer>',
        esc_attr($id),
        esc_attr($pieceset),
        esc_attr($boardsize),
        esc_attr($movelistposition),
        esc_attr($moveliststyle),
        $pgnfile, // Already converted to true/false
        esc_attr($fen),
        esc_html($pgn_content)
    );
}