<?php
/**
 * Fotky k závodům a role Fotograf.
 *
 * Fotograf vidí v administraci jen stránku „Nahrát fotky“: vybere proběhlý závod,
 * přetáhne fotky a může mazat jen své fotky. Nic jiného nevidí ani nezmění.
 */

defined( 'ABSPATH' ) || exit;

function bp_add_roles() {
	add_role( 'bp_fotograf', 'Fotograf', array(
		'read'             => true,
		'upload_files'     => true,
		'bp_upload_photos' => true,
	) );
	foreach ( array( 'administrator', 'editor' ) as $r ) {
		$role = get_role( $r );
		if ( $role ) {
			$role->add_cap( 'bp_upload_photos' );
		}
	}
}

function bp_is_photographer( $user = null ) {
	$user = $user ? $user : wp_get_current_user();
	return $user && in_array( 'bp_fotograf', (array) $user->roles, true ) && ! user_can( $user, 'edit_posts' );
}

/** Fotky na web se zmenší na nejvýš 2000 px (originál se nenechává). */
add_filter( 'big_image_size_threshold', function () {
	return 2000;
} );
add_filter( 'wp_generate_attachment_metadata', function ( $meta, $id ) {
	// Po zmenšení smažeme původní velký soubor, aby galerie nezabíraly zbytečně místo.
	if ( ! empty( $meta['original_image'] ) && get_post_meta( $id, '_bp_gallery', true ) ) {
		$orig = path_join( dirname( get_attached_file( $id ) ), $meta['original_image'] );
		if ( file_exists( $orig ) ) {
			wp_delete_file( $orig );
		}
		unset( $meta['original_image'] );
	}
	return $meta;
}, 20, 2 );

add_action( 'admin_menu', function () {
	add_menu_page( 'Fotky závodů', bp_is_photographer() ? 'Nahrát fotky' : 'Fotky závodů', 'bp_upload_photos', 'bp-fotky', 'bp_photos_page', 'dashicons-camera', 7 );

	if ( bp_is_photographer() ) {
		global $menu;
		foreach ( (array) $menu as $item ) {
			if ( isset( $item[2] ) && ! in_array( $item[2], array( 'bp-fotky', 'profile.php' ), true ) ) {
				remove_menu_page( $item[2] );
			}
		}
	}
}, 999 );

/** Fotograf se po přihlášení dostane rovnou k nahrávání a jinam nesmí. */
add_filter( 'login_redirect', function ( $to, $req, $user ) {
	return ( $user instanceof WP_User && bp_is_photographer( $user ) ) ? admin_url( 'admin.php?page=bp-fotky' ) : $to;
}, 10, 3 );

add_action( 'admin_init', function () {
	if ( ! bp_is_photographer() || wp_doing_ajax() ) {
		return;
	}
	global $pagenow;
	$page = isset( $_GET['page'] ) ? sanitize_key( $_GET['page'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	if ( in_array( $pagenow, array( 'profile.php', 'admin-post.php' ), true ) || ( 'admin.php' === $pagenow && 'bp-fotky' === $page ) ) {
		return;
	}
	wp_safe_redirect( admin_url( 'admin.php?page=bp-fotky' ) );
	exit;
} );

add_action( 'admin_bar_menu', function ( $bar ) {
	if ( bp_is_photographer() ) {
		foreach ( array( 'new-content', 'comments', 'wp-logo', 'updates' ) as $n ) {
			$bar->remove_node( $n );
		}
	}
}, 999 );

/** Fotograf v knihovně médií (např. z jiných míst) vidí jen své soubory. */
add_filter( 'ajax_query_attachments_args', function ( $q ) {
	if ( bp_is_photographer() ) {
		$q['author'] = get_current_user_id();
	}
	return $q;
} );

/** Závody, ke kterým lze nahrát fotky: proběhlé (a dnešní), nejnovější nahoře. */
function bp_photo_races() {
	$tomorrow = wp_date( 'Y-m-d', strtotime( '+1 day' ) );
	$from     = ( (int) wp_date( 'Y' ) - 1 ) . '-01-01';
	if ( current_user_can( 'edit_others_posts' ) ) {
		$from = '1990-01-01';
	}
	return bp_get_races( array( 'from' => $from, 'before' => $tomorrow, 'order' => 'DESC' ) );
}

function bp_photos_page() {
	$races = bp_photo_races();
	$sel   = isset( $_GET['zavod'] ) ? absint( $_GET['zavod'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
	if ( ! $sel && $races ) {
		$sel = $races[0]->ID;
	}
	$allowed = wp_list_pluck( $races, 'ID' );
	if ( $sel && ! in_array( $sel, $allowed, true ) && 'bp_zavod' === get_post_type( $sel ) && current_user_can( 'edit_others_posts' ) ) {
		$allowed[] = $sel;
		array_unshift( $races, get_post( $sel ) );
	}
	echo '<div class="wrap bp-photos"><h1>' . ( bp_is_photographer() ? 'Nahrát fotky' : 'Fotky závodů' ) . '</h1>';
	if ( ! $races ) {
		echo '<p>Zatím žádný závod neproběhl.</p></div>';
		return;
	}
	echo '<form method="get"><input type="hidden" name="page" value="bp-fotky"><label for="bp-zavod"><strong>Závod</strong></label><br><select id="bp-zavod" name="zavod" onchange="this.form.submit()">';
	foreach ( $races as $r ) {
		printf( '<option value="%d"%s>%s · %s</option>', (int) $r->ID, selected( $sel, $r->ID, false ), esc_html( $r->post_title ), esc_html( bp_fmt_date( bp_race_date( $r->ID ) ) ) );
	}
	echo '</select> <noscript><button class="button">Vybrat</button></noscript></form>';

	$max = wp_max_upload_size();
	printf(
		'<div class="bp-drop" id="bp-drop" tabindex="0" role="button" data-race="%d" data-nonce="%s" data-max="%d"><b>Přetáhněte sem fotky</b><span>nebo klikněte a vyberte. Web je sám zmenší a podepíše jménem %s. Nejvýš %s na fotku.</span><input type="file" id="bp-fi" accept="image/jpeg,image/png,image/webp" multiple hidden></div>',
		(int) $sel,
		esc_attr( wp_create_nonce( 'bp_photo' ) ),
		(int) $max,
		esc_html( wp_get_current_user()->display_name ),
		esc_html( size_format( $max ) )
	);
	echo '<p id="bp-progress" class="bp-progress" aria-live="polite"></p>';

	$ids = bp_gallery_ids( $sel );
	echo '<h2>V galerii: <span id="bp-count">' . count( $ids ) . '</span></h2><p class="description">Smazat můžete jen své fotky' . ( current_user_can( 'edit_others_posts' ) ? ' (správce smaže jakékoli)' : '' ) . '.</p><ul class="bp-thumbs" id="bp-thumbs">';
	foreach ( array_reverse( $ids ) as $id ) {
		echo bp_photo_thumb_html( $id ); // phpcs:ignore WordPress.Security.EscapeOutput
	}
	echo '</ul></div>';
}

function bp_photo_thumb_html( $id ) {
	$can = bp_can_delete_photo( $id );
	return sprintf(
		'<li data-id="%d"><img src="%s" alt="" loading="lazy"><span class="bp-by">%s</span>%s</li>',
		(int) $id,
		esc_url( wp_get_attachment_image_url( $id, 'thumbnail' ) ),
		esc_html( get_post_meta( $id, '_bp_fotograf', true ) ),
		$can ? '<button type="button" class="bp-del" aria-label="Smazat fotku">×</button>' : ''
	);
}

function bp_can_delete_photo( $id ) {
	if ( ! get_post_meta( $id, '_bp_gallery', true ) ) {
		return false;
	}
	return current_user_can( 'edit_others_posts' ) || (int) get_post_field( 'post_author', $id ) === get_current_user_id();
}

add_action( 'admin_enqueue_scripts', function ( $hook ) {
	if ( 'toplevel_page_bp-fotky' !== $hook ) {
		return;
	}
	wp_enqueue_style( 'bp-admin', BP_URL . 'assets/admin.css', array(), BP_VERSION );
	wp_enqueue_script( 'bp-photos', BP_URL . 'assets/photos.js', array(), BP_VERSION, true );
} );

add_action( 'wp_ajax_bp_photo_upload', function () {
	check_ajax_referer( 'bp_photo', 'nonce' );
	if ( ! current_user_can( 'bp_upload_photos' ) ) {
		wp_send_json_error( 'Nemáte oprávnění.', 403 );
	}
	$race = isset( $_POST['race'] ) ? absint( $_POST['race'] ) : 0;
	if ( 'bp_zavod' !== get_post_type( $race ) ) {
		wp_send_json_error( 'Neznámý závod.', 400 );
	}
	if ( ! current_user_can( 'edit_others_posts' ) && ! in_array( $race, wp_list_pluck( bp_photo_races(), 'ID' ), true ) ) {
		wp_send_json_error( 'K tomuto závodu nelze nahrávat.', 403 );
	}
	if ( empty( $_FILES['file'] ) ) {
		wp_send_json_error( 'Chybí soubor.', 400 );
	}
	$type = wp_check_filetype( sanitize_file_name( $_FILES['file']['name'] ?? '' ) );
	if ( ! in_array( $type['type'], array( 'image/jpeg', 'image/png', 'image/webp' ), true ) ) {
		wp_send_json_error( 'Jen fotky JPG, PNG nebo WebP.', 400 );
	}
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';

	// Fotky do složky podle ročníku a závodu.
	$sub = '/zavody/' . bp_race_year( $race ) . '/' . get_post_field( 'post_name', $race );
	$dir = function ( $d ) use ( $sub ) {
		$d['subdir'] = $sub;
		$d['path']   = $d['basedir'] . $sub;
		$d['url']    = $d['baseurl'] . $sub;
		return $d;
	};
	add_filter( 'upload_dir', $dir );
	$name = wp_get_current_user()->display_name;
	$id   = media_handle_upload( 'file', $race, array(
		'post_title'   => get_the_title( $race ) . ' ' . bp_race_year( $race ),
		'post_excerpt' => 'Foto: ' . $name,
		'meta_input'   => array( '_bp_gallery' => 1, '_bp_fotograf' => $name ),
	) );
	remove_filter( 'upload_dir', $dir );
	if ( is_wp_error( $id ) ) {
		wp_send_json_error( $id->get_error_message(), 400 );
	}
	update_post_meta( $id, '_bp_gallery', 1 );
	update_post_meta( $id, '_bp_fotograf', $name );
	wp_send_json_success( array( 'html' => bp_photo_thumb_html( $id ) ) );
} );

add_action( 'wp_ajax_bp_photo_delete', function () {
	check_ajax_referer( 'bp_photo', 'nonce' );
	$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
	if ( ! $id || 'attachment' !== get_post_type( $id ) || ! bp_can_delete_photo( $id ) ) {
		wp_send_json_error( 'Tuto fotku smazat nemůžete.', 403 );
	}
	wp_delete_attachment( $id, true );
	wp_send_json_success();
} );
