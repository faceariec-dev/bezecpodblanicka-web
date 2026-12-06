<?php
/**
 * Kontakt: [bp_kontakt] ukazuje centrální e-mail a organizátory (Nastavení → Běžec Podblanicka).
 * Zpracování starého formuláře zůstává kvůli zpětné kompatibilitě, formulář se už nezobrazuje.
 */

defined( 'ABSPATH' ) || exit;

add_shortcode( 'bp_kontakt', function () {
	$mail = bp_contact_email();
	ob_start();
	?>
	<div class="contact">
		<div class="panel contact-main">
			<h2>Napište nám</h2>
			<p>Dotazy k seriálu, pořadí a výsledkům posílejte na centrální e-mail:</p>
			<p><a class="btn pri" href="mailto:<?php echo esc_attr( $mail ); ?>"><?php echo esc_html( $mail ); ?></a></p>
		</div>
		<?php
		$rows = array_filter( array_map( 'trim', preg_split( '/\R/', (string) bp_setting( 'bp_organizatori' ) ) ) );
		if ( $rows ) :
			?>
			<div class="panel">
				<h2>Organizátoři seriálu</h2>
				<ul class="people">
				<?php
				foreach ( $rows as $row ) {
					$c = array_map( 'trim', explode( '|', $row ) );
					echo '<li><b>' . esc_html( $c[0] ) . '</b>' . ( ! empty( $c[3] ) ? ' <span class="muted">· ' . esc_html( $c[3] ) . '</span>' : '' );
					if ( ! empty( $c[1] ) ) {
						echo '<br><a href="mailto:' . esc_attr( $c[1] ) . '">' . esc_html( $c[1] ) . '</a>';
					}
					if ( ! empty( $c[2] ) ) {
						echo '<br><a href="tel:' . esc_attr( preg_replace( '/[^\d+]/', '', $c[2] ) ) . '">' . esc_html( $c[2] ) . '</a>';
					}
					echo '</li>';
				}
				?>
				</ul>
			</div>
		<?php endif; ?>
	</div>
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
