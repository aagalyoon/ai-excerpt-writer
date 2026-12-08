<?php
/**
 * Plugin Name: AI Excerpt Writer
 * Description: Writes a short post excerpt with Claude from the post editor.
 * Version: 1.0.0
 * Author: Adam Galyoon
 * License: GPL-2.0-or-later
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Text Domain: ai-excerpt-writer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const AIEW_OPTION = 'aiew_settings';

function aiew_settings() {
	return wp_parse_args(
		get_option( AIEW_OPTION, array() ),
		array(
			'api_key' => '',
			'model'   => 'claude-haiku-5-5',
			'words'   => 40,
		)
	);
}

add_action( 'admin_menu', function () {
	add_options_page( 'AI Excerpt Writer', 'AI Excerpt Writer', 'manage_options', 'ai-excerpt-writer', 'aiew_settings_page' );
} );

add_action( 'admin_init', function () {
	register_setting( 'aiew', AIEW_OPTION, array(
		'sanitize_callback' => function ( $in ) {
			$old = aiew_settings();
			return array(
				'api_key' => ! empty( $in['api_key'] ) ? sanitize_text_field( $in['api_key'] ) : $old['api_key'],
				'model'   => sanitize_text_field( $in['model'] ?? $old['model'] ),
				'words'   => max( 10, min( 150, absint( $in['words'] ?? 40 ) ) ),
			);
		},
	) );
} );

function aiew_settings_page() {
	$s = aiew_settings();
	?>
	<div class="wrap">
		<h1>AI Excerpt Writer</h1>
		<form method="post" action="options.php">
			<?php settings_fields( 'aiew' ); ?>
			<table class="form-table">
				<tr>
					<th><label for="aiew_key">Anthropic API key</label></th>
					<td><input id="aiew_key" type="password" class="regular-text" name="<?php echo AIEW_OPTION; ?>[api_key]" value="" placeholder="<?php echo $s['api_key'] ? 'Saved. Leave blank to keep it.' : 'sk-ant-...'; ?>" autocomplete="off"></td>
				</tr>
				<tr>
					<th><label for="aiew_model">Model</label></th>
					<td><input id="aiew_model" class="regular-text" name="<?php echo AIEW_OPTION; ?>[model]" value="<?php echo esc_attr( $s['model'] ); ?>"></td>
				</tr>
				<tr>
					<th><label for="aiew_words">Target length (words)</label></th>
					<td><input id="aiew_words" type="number" min="10" max="150" name="<?php echo AIEW_OPTION; ?>[words]" value="<?php echo esc_attr( $s['words'] ); ?>"></td>
				</tr>
			</table>
			<?php submit_button(); ?>
		</form>
	</div>
	<?php
}

add_action( 'add_meta_boxes', function () {
	foreach ( get_post_types_by_support( 'excerpt' ) as $type ) {
		add_meta_box( 'aiew', 'AI Excerpt', 'aiew_meta_box', $type, 'side' );
	}
} );

function aiew_meta_box( $post ) {
	?>
	<p>Write an excerpt from the saved post content.</p>
	<button type="button" class="button" id="aiew-go" data-post="<?php echo esc_attr( $post->ID ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'aiew_' . $post->ID ) ); ?>">Generate excerpt</button>
	<p id="aiew-out" style="margin-top:10px"></p>
	<script>
	(function () {
		var btn = document.getElementById('aiew-go');
		var out = document.getElementById('aiew-out');
		btn.addEventListener('click', function () {
			btn.disabled = true;
			out.textContent = 'Writing...';
			var body = new FormData();
			body.append('action', 'aiew_generate');
			body.append('post_id', btn.dataset.post);
			body.append('_ajax_nonce', btn.dataset.nonce);
			fetch(ajaxurl, { method: 'POST', body: body, credentials: 'same-origin' })
				.then(function (r) { return r.json(); })
				.then(function (r) {
					if (!r.success) { out.textContent = r.data || 'Something went wrong.'; return; }
					out.textContent = r.data;
					if (window.wp && wp.data && wp.data.dispatch('core/editor')) {
						wp.data.dispatch('core/editor').editPost({ excerpt: r.data });
					} else {
						var field = document.getElementById('excerpt');
						if (field) { field.value = r.data; }
					}
				})
				.catch(function () { out.textContent = 'Request failed.'; })
				.finally(function () { btn.disabled = false; });
		});
	})();
	</script>
	<?php
}

add_action( 'wp_ajax_aiew_generate', function () {
	$post_id = absint( $_POST['post_id'] ?? 0 );
	check_ajax_referer( 'aiew_' . $post_id );
	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		wp_send_json_error( 'Not allowed.', 403 );
	}

	$s = aiew_settings();
	if ( ! $s['api_key'] ) {
		wp_send_json_error( 'Add your Anthropic API key under Settings > AI Excerpt Writer.' );
	}

	$post    = get_post( $post_id );
	$content = trim( wp_strip_all_tags( strip_shortcodes( $post->post_content ) ) );
	if ( '' === $content ) {
		wp_send_json_error( 'Save some post content first.' );
	}

	$prompt = sprintf(
		"Write an excerpt of about %d words for this blog post titled \"%s\". Plain text, one paragraph, no quotes or preamble.\n\n%s",
		$s['words'],
		$post->post_title,
		mb_substr( $content, 0, 20000 )
	);

	$res = wp_remote_post( 'https://api.anthropic.com/v1/messages', array(
		'timeout' => 30,
		'headers' => array(
			'x-api-key'         => $s['api_key'],
			'anthropic-version' => '2023-06-01',
			'content-type'      => 'application/json',
		),
		'body'    => wp_json_encode( array(
			'model'      => $s['model'],
			'max_tokens' => 400,
			'messages'   => array( array( 'role' => 'user', 'content' => $prompt ) ),
		) ),
	) );

	if ( is_wp_error( $res ) ) {
		wp_send_json_error( $res->get_error_message() );
	}
	$data = json_decode( wp_remote_retrieve_body( $res ), true );
	if ( 200 !== wp_remote_retrieve_response_code( $res ) ) {
		wp_send_json_error( $data['error']['message'] ?? 'API error.' );
	}

	$text = '';
	foreach ( $data['content'] ?? array() as $block ) {
		if ( 'text' === ( $block['type'] ?? '' ) ) {
			$text .= $block['text'];
		}
	}
	wp_send_json_success( sanitize_textarea_field( trim( $text ) ) );
} );
