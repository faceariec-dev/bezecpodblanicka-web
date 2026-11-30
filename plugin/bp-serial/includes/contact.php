<?php
/**
 * Kontaktní formulář: [bp_kontakt]
 * Ochrana proti spamu bez cizí služby: skryté pole a minimální doba vyplnění.
 */

defined( 'ABSPATH' ) || exit;

add_shortcode( 'bp_kontakt', function () {
	$state = isset( $_GET['odeslano'] ) ? sanitize_key( $_GET['odeslano'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	ob_start();
	if ( 'ano' === $state ) {
		echo '<p class="bp-ok" role="status">Děkujeme, zpráva je odeslaná. Odpovíme e-mailem.</p>';
	} elseif ( 'chyba' === $state ) {
		echo '<p class="bp-err" role="alert">Zprávu se nepodařilo odeslat. Zkuste to prosím znovu, nebo napište na ' . esc_html( bp_contact_email() ) . '.</p>';
	}
	?>
	<form class="panel bp-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="bp_kontakt">
		<input type="hidden" name="t" value="<?php echo esc_attr( time() ); ?>">
		<input type="hidden" name="back" value="<?php echo esc_url( get_permalink() ); ?>">
		<?php wp_nonce_field( 'bp_kontakt', 'bp_kontakt_nonce' ); ?>
		<div class="bp-hp" aria-hidden="true"><label>Web <input type="text" name="web" tabindex="-1" autocomplete="off"></label></div>
		<label for="c-name">Jméno<input type="text" id="c-name" name="jmeno" required maxlength="100" autocomplete="name"></label>
		<label for="c-mail">E-mail<input type="email" id="c-mail" name="email" required maxlength="200" autocomplete="email"></label>
		<label for="c-text">Zpráva<textarea id="c-text" name="zprava" rows="5" required maxlength="5000"></textarea></label>
		<div class="btns"><button class="btn dk" type="submit">Odeslat</button></div>
	</form>
	<?php
	return ob_get_clean();
} );

function bp_handle_contact() {
	$back = esc_url_raw( wp_unslash( $_POST['back'] ?? home_url( '/' ) ) );
	$fail = function () use ( $back ) {
		wp_safe_redirect( add_query_arg( 'odeslano', 'chyba', $back ) );
		exit;
	};
	if ( ! isset( $_POST['bp_kontakt_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['bp_kontakt_nonce'] ), 'bp_kontakt' ) ) {
		$fail();
	}
	$t = (int) ( $_POST['t'] ?? 0 );
	// Robot: vyplnil skryté pole nebo odeslal za méně než 3 s. Tváříme se, že prošlo.
	if ( ! empty( $_POST['web'] ) || time() - $t < 3 ) {
		wp_safe_redirect( add_query_arg( 'odeslano', 'ano', $back ) );
		exit;
	}
	$name  = sanitize_text_field( wp_unslash( $_POST['jmeno'] ?? '' ) );
	$email = sanitize_email( wp_unslash( $_POST['email'] ?? '' ) );
	$text  = sanitize_textarea_field( wp_unslash( $_POST['zprava'] ?? '' ) );
	if ( ! $name || ! is_email( $email ) || ! $text ) {
		$fail();
	}
	// Omezení: nejvýš 5 zpráv za hodinu z jedné adresy.
	$ip  = md5( sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ?? '' ) ) );
	$key = 'bp_kontakt_' . $ip;
	$cnt = (int) get_transient( $key );
	if ( $cnt >= 5 ) {
		$fail();
	}
	set_transient( $key, $cnt + 1, HOUR_IN_SECONDS );
	$sent = wp_mail(
		bp_contact_email(),
		'[Běžec Podblanicka] Zpráva od ' . $name,
		$text . "\n\n--\n" . $name . ' <' . $email . ">\nOdesláno z formuláře na " . home_url( '/' ),
		array( 'Reply-To: ' . $name . ' <' . $email . '>' )
	);
	wp_safe_redirect( add_query_arg( 'odeslano', $sent ? 'ano' : 'chyba', $back ) );
	exit;
}
add_action( 'admin_post_nopriv_bp_kontakt', 'bp_handle_contact' );
add_action( 'admin_post_bp_kontakt', 'bp_handle_contact' );
