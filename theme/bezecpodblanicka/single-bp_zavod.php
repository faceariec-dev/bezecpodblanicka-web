<?php
/**
 * Stránka závodu: údaje z formuláře, výsledky, fotky a odkazy na jiné ročníky.
 */

get_header();
if ( ! bpt_plugin_ok() ) {
	get_footer();
	return;
}
the_post();
$id    = get_the_ID();
$d     = bp_race_date( $id );
$year  = bp_race_year( $id );
$past  = bp_is_past( $id );
$event = bp_is_event( $id );
$num   = bp_race_number( $id );
$img   = bp_race_image_url( $id, 'full' ) ?: bpt_img( 'hero.jpg' );
$res   = bp_results_links( $id );
$photo = bp_gallery_ids( $id );
$prop  = bp_propozice_url( $id );
$reg   = bp_registration( $id );
$prev  = ! $past && ! $event ? bp_previous_edition( $id ) : null; // u budoucího závodu ukážeme loňský ročník
$prev_res   = $prev ? bp_results_links( $prev->ID ) : array();
$prev_photo = $prev && ! $photo ? bp_gallery_ids( $prev->ID, 12 ) : array();
$prev_year  = $prev ? bp_race_year( $prev->ID ) : 0;

$eyebrow = $event ? 'Akce seriálu' : ( $num ? $num . '. závod seriálu ' . $year : 'Závod seriálu ' . $year );
if ( ! $event && ! bp_meta( $id, 'bodovany', '1' ) ) {
	$eyebrow .= ' · nebodovaný';
}
$eyebrow .= $past ? ' · proběhl' : ' · ' . mb_strtolower( bp_until( $d ) );
?>
<div class="racehead" style="background-image:url('<?php echo esc_url( $img ); ?>')"><div class="wrap">
	<a href="<?php echo esc_url( $past ? bp_url( 'vysledky', $year ) : home_url( '/' ) ); ?>" class="small">← <?php echo esc_html( $past ? 'Výsledky a fotky ' . $year : 'Termínovka' ); ?></a>
	<div class="eyebrow"><?php echo esc_html( $eyebrow ); ?></div>
	<h1><?php echo esc_html( get_the_title() . ' ' . $year ); ?></h1>
	<?php if ( $p = bp_meta( $id, 'poznamka' ) ) : ?><div class="alert"><?php echo esc_html( $p ); ?></div><?php endif; ?>
	<div class="btns">
		<?php if ( $past && $res ) : ?><a class="btn pri" href="#vysledky">Výsledky</a><?php endif; ?>
		<?php if ( $photo ) : ?><a class="btn <?php echo $past && $res ? 'sec' : 'pri'; ?>" href="#fotky">Fotky</a><?php endif; ?>
		<?php if ( ! $past && $prop ) : ?><a class="btn pri" href="<?php echo esc_url( $prop ); ?>">Propozice</a><?php endif; ?>
		<?php if ( ! $past && $reg && 'Online' === $reg[0]['label'] ) : ?><a class="btn sec" href="<?php echo esc_url( $reg[0]['url'] ); ?>" rel="noopener">Registrace ↗</a><?php endif; ?>
	</div>
</div></div>

<section class="wrap"><div class="two">
	<div class="tbl info"><table><tbody>
		<tr><th>Datum a start</th><td><?php echo esc_html( bp_race_when( $id ) ); ?></td></tr>
		<?php if ( $m = bp_meta( $id, 'misto' ) ) : ?><tr><th>Místo</th><td><?php echo esc_html( $m ); ?><?php if ( $mu = bp_meta( $id, 'mapy_url' ) ) : ?> · <a href="<?php echo esc_url( $mu ); ?>" rel="noopener">Mapa ↗</a><?php endif; ?></td></tr><?php endif; ?>
		<?php if ( $t = bp_meta( $id, 'trate' ) ) : ?><tr><th>Tratě</th><td><?php echo nl2br( esc_html( $t ) ); ?></td></tr><?php endif; ?>
		<?php if ( $k = bp_meta( $id, 'kategorie_trate' ) ) : ?><tr><th>Kdo běží kterou trať</th><td><?php echo nl2br( esc_html( $k ) ); ?></td></tr><?php endif; ?>
		<?php if ( $prop ) : ?><tr><th>Propozice</th><td><a href="<?php echo esc_url( $prop ); ?>"><?php echo esc_html( 'PDF' === bp_ext_label( $prop ) || 'DOC' === bp_ext_label( $prop ) ? 'Stáhnout propozice (' . bp_ext_label( $prop ) . ')' : preg_replace( '#^https?://(www\.)?#', '', $prop ) . ' ↗' ); ?></a></td></tr><?php endif; ?>
		<?php if ( $reg && ! $past ) : ?><tr><th>Registrace</th><td><?php foreach ( $reg as $i => $r ) : ?><?php echo $i ? '<br>' : ''; ?><?php echo esc_html( $r['label'] ); ?>: <?php if ( $r['url'] ) : ?><a href="<?php echo esc_url( $r['url'] ); ?>" rel="noopener"><?php echo esc_html( $r['value'] ); ?></a><?php else : ?><?php echo esc_html( $r['value'] ); ?><?php endif; ?><?php endforeach; ?></td></tr><?php endif; ?>
		<?php if ( $s = bp_meta( $id, 'startovne' ) ) : ?><tr><th>Startovné</th><td><?php echo esc_html( $s ); ?> <span class="muted small">(závazné v propozicích)</span></td></tr><?php endif; ?>
		<?php if ( $po = bp_meta( $id, 'poradatel' ) ) : ?><tr><th>Pořadatel</th><td><?php echo esc_html( $po ); ?><?php if ( $pw = bp_meta( $id, 'poradatel_web' ) ) : ?> · <a href="<?php echo esc_url( $pw ); ?>" rel="noopener">web ↗</a><?php endif; ?></td></tr><?php endif; ?>
	</tbody></table></div>

	<div class="panel" id="vysledky"><h2>Výsledky</h2>
		<?php if ( $res ) : ?>
			<div class="files">
				<?php foreach ( $res as $l ) : ?>
					<a class="file" href="<?php echo esc_url( $l['url'] ); ?>"<?php echo '↗' === $l['ext'] ? ' rel="noopener" target="_blank"' : ''; ?>><span class="ext<?php echo 'PDF' === $l['ext'] ? ' pdf' : ''; ?>"><?php echo esc_html( $l['ext'] ); ?></span><div><b><?php echo esc_html( $l['label'] ); ?></b><div class="muted small"><?php echo esc_html( $l['note'] ); ?></div></div></a>
				<?php endforeach; ?>
				<?php if ( ! $event && ( bp_standings_count( $year ) || bp_standings_downloads( $year ) ) ) : ?>
					<a class="file" href="<?php echo esc_url( bp_url( 'poradi', $year ) ); ?>"><span class="ext">Pořadí</span><div><b>Pořadí seriálu <?php echo (int) $year; ?></b><div class="muted small">najděte se podle jména</div></div></a>
				<?php endif; ?>
			</div>
		<?php elseif ( $past && ! $event ) : ?>
			<p class="muted">Výsledky doplníme, jakmile je pořadatel zveřejní.</p>
		<?php elseif ( $event ) : ?>
			<p class="muted">Tato akce nemá vlastní výsledky.</p>
		<?php else : ?>
			<p class="muted">Výsledky budou po závodě. Kontakty, harmonogram a ceny najdete v propozicích pořadatele.</p>
			<?php if ( $prev_res ) : ?>
				<h3 style="font-size:20px;margin:14px 0 8px">Loňský ročník <?php echo (int) $prev_year; ?></h3>
				<div class="chips">
					<?php foreach ( $prev_res as $l ) : ?><a class="chip" href="<?php echo esc_url( $l['url'] ); ?>"<?php echo '↗' === $l['ext'] ? ' rel="noopener" target="_blank"' : ''; ?>>Výsledky <?php echo (int) $prev_year; ?><?php echo '↗' === $l['ext'] ? ' ↗' : ' <small>' . esc_html( $l['ext'] ) . '</small>'; ?></a><?php endforeach; ?>
					<a class="chip g" href="<?php echo esc_url( get_permalink( $prev ) ); ?>">Celý ročník <?php echo (int) $prev_year; ?></a>
				</div>
			<?php endif; ?>
		<?php endif; ?>
	</div>
</div></section>

<?php if ( $photo || bp_meta( $id, 'foto_odkaz' ) ) :
	$authors = bp_gallery_authors( $id );
	?>
<section class="wrap" style="padding-top:0" id="fotky"><div class="panel">
	<div class="head" style="margin:0"><h2>Fotky</h2><span class="muted small"><?php echo $authors ? esc_html( 'Foto: ' . implode( ', ', $authors ) ) : ''; ?><?php echo $photo ? ' · klikem přes celou obrazovku' : ''; ?></span></div>
	<?php if ( $photo ) : ?>
		<div class="gal" data-gallery>
			<?php foreach ( $photo as $pid ) :
				$full = wp_get_attachment_image_url( $pid, 'full' );
				?>
				<a href="<?php echo esc_url( $full ); ?>" data-by="<?php echo esc_attr( get_post_meta( $pid, '_bp_fotograf', true ) ); ?>"><?php echo wp_get_attachment_image( $pid, 'medium', false, array( 'loading' => 'lazy', 'alt' => get_the_title() . ' ' . $year ) ); ?></a>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>
	<?php if ( $fu = bp_meta( $id, 'foto_odkaz' ) ) : ?><p><a class="btn sec" href="<?php echo esc_url( $fu ); ?>" rel="noopener" target="_blank">Další fotky ↗</a></p><?php endif; ?>
</div></section>
<?php endif; ?>

<?php if ( $prev_photo ) : ?>
<section class="wrap" style="padding-top:0" id="fotky"><div class="panel">
	<div class="head" style="margin:0"><h2>Fotky z loňska</h2><a class="chip g" href="<?php echo esc_url( get_permalink( $prev ) ); ?>#fotky">Všechny fotky <?php echo (int) $prev_year; ?> (<?php echo (int) bp_gallery_count( $prev->ID ); ?>)</a></div>
	<div class="gal" data-gallery>
		<?php foreach ( $prev_photo as $pid ) : ?>
			<a href="<?php echo esc_url( wp_get_attachment_image_url( $pid, 'full' ) ); ?>" data-by="<?php echo esc_attr( get_post_meta( $pid, '_bp_fotograf', true ) ); ?>"><?php echo wp_get_attachment_image( $pid, 'medium', false, array( 'loading' => 'lazy', 'alt' => get_the_title() . ' ' . $prev_year ) ); ?></a>
		<?php endforeach; ?>
	</div>
</div></section>
<?php endif; ?>

<?php
$hist = bp_race_history( $id );
if ( count( $hist ) > 1 ) : ?>
<section class="wrap" style="padding-top:0"><div class="panel"><h2>Ročníky tohoto závodu</h2>
	<div class="chips"><?php foreach ( $hist as $h ) : ?><?php if ( $h->ID === $id ) : ?><span class="chip" aria-current="page"><?php echo (int) $year; ?></span><?php else : ?><a class="chip g" href="<?php echo esc_url( get_permalink( $h ) ); ?>"><?php echo (int) bp_race_year( $h->ID ); ?></a><?php endif; ?><?php endforeach; ?></div>
</div></section>
<?php endif; ?>
<?php
get_footer();
