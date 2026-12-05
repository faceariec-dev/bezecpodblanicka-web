<?php
// Test načtení souborů pořadí (bez WordPressu): php dev/audit/test-poradi.php soubor.xlsx …
define( 'ABSPATH', '/' );
function remove_accents( $s ) { return iconv( 'UTF-8', 'ASCII//TRANSLIT', $s ); }
$src = file_get_contents( __DIR__ . '/../../plugin/bp-serial/includes/standings.php' );
foreach ( array( 'bp_normalize', 'bp_rows_to_table', 'bp_read_xlsx' ) as $fn ) {
	preg_match( '/function ' . $fn . '\b.*?\n}\n/s', $src, $m );
	eval( $m[0] );
}
foreach ( array_slice( $argv, 1 ) as $f ) {
	echo "===== $f\n";
	foreach ( bp_read_xlsx( $f ) as $sheet => $rows ) {
		$t = bp_rows_to_table( $rows );
		if ( ! $t ) { echo "-- list $sheet: bez tabulky\n"; continue; }
		echo "-- list $sheet: " . count( $t['rows'] ) . " řádků\n" . implode( ' | ', $t['headers'] ) . "\n";
		$k = array();
		foreach ( $t['rows'] as $r ) { $c = $r['kat'] ?? ''; $k[ $c ] = ( $k[ $c ] ?? 0 ) + 1; }
		foreach ( $k as $c => $n ) echo "   kategorie '$c': $n\n";
		foreach ( array( 0, 1, count( $t['rows'] ) - 1 ) as $i ) echo '   ' . json_encode( array_values( array_slice( $t['rows'][ $i ], 0, 8 ) ), JSON_UNESCAPED_UNICODE ) . "\n";
	}
}
