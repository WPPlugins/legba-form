<?php
/**
 * File uploads: type and size checks, private storage (random names, direct access blocked)
 * and downloads for the team only.
 *
 * @package LegbaForm
 */

namespace LegbaForm;

defined( 'ABSPATH' ) || exit;

/**
 * Uploads.
 */
class Uploads {

	/**
	 * Hooks.
	 */
	public static function hooks() {
		add_action( 'admin_post_legba_form_file', array( __CLASS__, 'download' ) );
	}

	/**
	 * Base folder (absolute) and protection files.
	 *
	 * @return string
	 */
	public static function base_dir() {
		$up  = wp_upload_dir( null, false );
		$dir = trailingslashit( $up['basedir'] ) . 'legba-form';
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		if ( ! file_exists( $dir . '/index.php' ) ) {
			file_put_contents( $dir . '/index.php', "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- protection file.
		}
		if ( ! file_exists( $dir . '/.htaccess' ) ) {
			file_put_contents( $dir . '/.htaccess', "Require all denied\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- protection file.
		}
		return $dir;
	}

	/**
	 * Normalized list of uploaded files for an input name.
	 *
	 * @param string $input Input name.
	 * @return array[] [name, type, tmp_name, error, size]
	 */
	public static function from_request( $input ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput -- public form; each file is checked below.
		if ( empty( $_FILES[ $input ] ) || ! is_array( $_FILES[ $input ]['name'] ) ) {
			return array();
		}
		$f = $_FILES[ $input ];
		// phpcs:enable
		$out = array();
		foreach ( $f['name'] as $i => $name ) {
			if ( '' === (string) $name || ( isset( $f['error'][ $i ] ) && UPLOAD_ERR_NO_FILE === (int) $f['error'][ $i ] ) ) {
				continue;
			}
			$out[] = array(
				'name'     => sanitize_file_name( (string) $name ),
				'type'     => isset( $f['type'][ $i ] ) ? sanitize_mime_type( (string) $f['type'][ $i ] ) : '',
				'tmp_name' => isset( $f['tmp_name'][ $i ] ) ? (string) $f['tmp_name'][ $i ] : '',
				'error'    => isset( $f['error'][ $i ] ) ? (int) $f['error'][ $i ] : UPLOAD_ERR_NO_FILE,
				'size'     => isset( $f['size'][ $i ] ) ? (int) $f['size'][ $i ] : 0,
			);
		}
		return $out;
	}

	/**
	 * Whether visitors may attach files (site setting, logged-in rule, form setting).
	 *
	 * @param array $s Form settings (empty = site rule only).
	 * @return bool
	 */
	public static function enabled( array $s = array() ) {
		if ( ! Settings::get( 'uploads_enabled' ) ) {
			return false;
		}
		if ( Settings::get( 'uploads_logged' ) && ! is_user_logged_in() ) {
			return false;
		}
		return ! isset( $s['allow_files'] ) || ! empty( $s['allow_files'] );
	}

	/**
	 * A file field limited by the site rules: accepted types in the site list, size under
	 * the site maximum. Pure apart from settings.
	 *
	 * @param array $f Field.
	 * @return array
	 */
	public static function effective( array $f ) {
		$site          = array_filter( array_map( 'sanitize_key', explode( ',', str_replace( array( '.', ' ' ), array( '', ',' ), (string) Settings::get( 'uploads_types' ) ) ) ) );
		$own           = array_filter( explode( ',', (string) $f['accept'] ) );
		$accept        = $site ? array_values( array_intersect( $own, $site ) ) : $own;
		$f['accept']   = implode( ',', $accept ? $accept : array( 'pdf' ) );
		$f['max_size'] = min( (int) $f['max_size'], max( 1, (int) Settings::get( 'uploads_max_mb' ) ) );
		return $f;
	}

	/**
	 * Checks files against a field. Pure apart from WP helpers.
	 *
	 * @param array   $f     Field.
	 * @param array[] $files Files.
	 * @return string '' or error.
	 */
	public static function check( array $f, array $files ) {
		$f = self::effective( $f );
		if ( ! $files ) {
			return ! empty( $f['required'] ) ? ( '' !== $f['error'] ? $f['error'] : __( 'This field is required.', 'legba-form' ) ) : '';
		}
		if ( count( $files ) > (int) $f['max_files'] ) {
			/* translators: %d: number of files. */
			return sprintf( _n( 'You can send %d file at most.', 'You can send %d files at most.', (int) $f['max_files'], 'legba-form' ), (int) $f['max_files'] );
		}
		$allowed = explode( ',', $f['accept'] );
		foreach ( $files as $file ) {
			if ( UPLOAD_ERR_OK !== $file['error'] ) {
				return __( 'The file could not be uploaded. Please try again.', 'legba-form' );
			}
			if ( $file['size'] > (int) $f['max_size'] * 1048576 ) {
				/* translators: %d: size in megabytes. */
				return sprintf( __( 'Each file must be %d MB or less.', 'legba-form' ), (int) $f['max_size'] );
			}
			$ext = strtolower( pathinfo( $file['name'], PATHINFO_EXTENSION ) );
			if ( ! in_array( $ext, $allowed, true ) || in_array( $ext, array( 'php', 'phtml', 'phar', 'js', 'html', 'htm', 'svg', 'exe', 'sh' ), true ) ) {
				return __( 'This type of file is not accepted.', 'legba-form' );
			}
			$check = wp_check_filetype_and_ext( $file['tmp_name'], $file['name'] );
			if ( empty( $check['ext'] ) || empty( $check['type'] ) ) {
				return __( 'This type of file is not accepted.', 'legba-form' );
			}
		}
		return '';
	}

	/**
	 * Stores checked files of a form.
	 *
	 * @param int     $form_id Form.
	 * @param array[] $files   Files.
	 * @return array[] [name, file (relative), size, type]
	 */
	public static function store( $form_id, array $files ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$base   = self::base_dir();
		$sub    = '/' . (int) $form_id . '/' . gmdate( 'Y/m' );
		$folder = static function ( $dirs ) use ( $base, $sub ) {
			$dirs['path']   = $base . $sub;
			$dirs['url']    = '';
			$dirs['subdir'] = $sub;
			return $dirs;
		};
		$out    = array();
		add_filter( 'upload_dir', $folder, 99 );
		foreach ( $files as $file ) {
			$res = wp_handle_upload(
				$file,
				array(
					'test_form'                => false,
					'unique_filename_callback' => static function ( $dir, $name, $ext ) {
						return wp_generate_password( 12, false ) . '-' . sanitize_file_name( pathinfo( $name, PATHINFO_FILENAME ) ) . $ext;
					},
				)
			);
			if ( empty( $res['file'] ) ) {
				continue;
			}
			$out[] = array(
				'name' => $file['name'],
				'file' => ltrim( str_replace( wp_normalize_path( $base ), '', wp_normalize_path( $res['file'] ) ), '/' ),
				'size' => (int) $file['size'],
				'type' => isset( $res['type'] ) ? (string) $res['type'] : '',
			);
		}
		remove_filter( 'upload_dir', $folder, 99 );
		return $out;
	}

	/**
	 * Absolute paths of the files of an entry.
	 *
	 * @param object $entry Entry.
	 * @return string[]
	 */
	public static function paths( $entry ) {
		$base = self::base_dir();
		$out  = array();
		foreach ( (array) $entry->data as $value ) {
			if ( ! is_array( $value ) ) {
				continue;
			}
			foreach ( $value as $item ) {
				if ( is_array( $item ) && isset( $item['file'] ) && false === strpos( (string) $item['file'], '..' ) ) {
					$path = $base . '/' . $item['file'];
					if ( is_readable( $path ) ) {
						$out[] = $path;
					}
				}
			}
		}
		return $out;
	}

	/**
	 * Deletes the files of an entry.
	 *
	 * @param object $entry Entry.
	 */
	public static function delete_entry_files( $entry ) {
		foreach ( self::paths( $entry ) as $path ) {
			wp_delete_file( $path );
		}
	}

	/**
	 * Download link of a file (team only).
	 *
	 * @param int    $entry_id Entry.
	 * @param string $file     Relative file.
	 * @return string
	 */
	public static function url( $entry_id, $file ) {
		return wp_nonce_url( admin_url( 'admin-post.php?action=legba_form_file&entry=' . (int) $entry_id . '&file=' . rawurlencode( (string) $file ) ), 'legba_form_file_' . (int) $entry_id );
	}

	/**
	 * Streams a file to an authorized user.
	 */
	public static function download() {
		$entry_id = isset( $_GET['entry'] ) ? absint( $_GET['entry'] ) : 0;
		check_admin_referer( 'legba_form_file_' . $entry_id );
		if ( ! current_user_can( Settings::capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'legba-form' ), 403 );
		}
		$file  = isset( $_GET['file'] ) ? sanitize_text_field( wp_unslash( $_GET['file'] ) ) : '';
		$entry = Entries::find( $entry_id );
		$path  = '';
		$name  = '';
		if ( $entry ) {
			foreach ( (array) $entry->data as $value ) {
				foreach ( is_array( $value ) ? $value : array() as $item ) {
					if ( is_array( $item ) && isset( $item['file'] ) && $item['file'] === $file && false === strpos( $file, '..' ) ) {
						$path = self::base_dir() . '/' . $file;
						$name = $item['name'];
					}
				}
			}
		}
		if ( '' === $path || ! is_readable( $path ) ) {
			wp_die( esc_html__( 'File not found.', 'legba-form' ), 404 );
		}
		$type = wp_check_filetype( $path );
		nocache_headers();
		header( 'Content-Type: ' . ( $type['type'] ? $type['type'] : 'application/octet-stream' ) );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $name ) . '"' );
		header( 'Content-Length: ' . filesize( $path ) );
		header( 'X-Content-Type-Options: nosniff' );
		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- private download.
		exit;
	}
}
