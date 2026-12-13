<?php
namespace YomSheep;

use YomSheep\Import\Dataset;
use YomSheep\Import\Import_Limits;
use YomSheep\Import\Import_Router;
use YomSheep\Import\Import_Session;
use YomSheep\Security\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Native Admin Interface for Data Import
 */
class Admin {

	/**
	 * Singleton Instance
	 */
	protected static $instance = null;

	/** @var Import_Router */
	private $router;

	public static function instance() {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		$this->router = new Import_Router();

		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_action( 'admin_post_yom_sheep_import', array( $this, 'handle_import' ) );
		add_action( 'admin_post_yom_sheep_process_sheet', array( $this, 'handle_process_sheet' ) );
		add_action( 'admin_post_yom_sheep_publish_dataset', array( $this, 'handle_publish' ) );
		add_action( 'admin_post_yom_sheep_unpublish_dataset', array( $this, 'handle_unpublish' ) );
		add_action( 'admin_post_yom_sheep_delete_dataset', array( $this, 'handle_delete' ) );
	}

	/**
	 * Load the quickstart copy control only on that screen.
	 *
	 * @param string $hook Current admin hook.
	 */
	public function enqueue_admin_assets( $hook ) {
		if ( 'toplevel_page_yom-sheep' !== $hook ) {
			return;
		}

		wp_enqueue_style(
			'yom-sheep-admin',
			YOM_SHEEP_URL . 'assets/css/yom-sheep-admin.css',
			array(),
			YOM_SHEEP_VERSION
		);
		wp_enqueue_script(
			'yom-sheep-admin',
			YOM_SHEEP_URL . 'assets/js/yom-sheep-admin.js',
			array(),
			YOM_SHEEP_VERSION,
			true
		);

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin screen route. Capability is enforced by the menu. Value is sanitized and allow-listed.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
		if ( 'quickstart' !== $tab ) {
			return;
		}

		wp_enqueue_script(
			'yom-sheep-admin-quickstart',
			YOM_SHEEP_URL . 'assets/js/yom-sheep-admin-quickstart.js',
			array(),
			YOM_SHEEP_VERSION,
			true
		);
	}

	/**
	 * Register Admin Menu
	 */
	public function register_menu() {
		add_menu_page(
			__( 'Yet One More SheeP', 'yet-one-more-sheep' ),
			__( 'Yet One More SheeP', 'yet-one-more-sheep' ),
			Schema::manage_cap(),
			'yom-sheep',
			array( $this, 'render_page' ),
			'dashicons-media-spreadsheet',
			25
		);
	}

	/**
	 * Render the Main Admin Page (Router)
	 */
	public function render_page() {
		if ( ! current_user_can( Schema::manage_cap() ) ) {
			wp_die( esc_html__( 'You do not have permission to manage datasets.', 'yet-one-more-sheep' ) );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin screen route. Capability is checked above. Value is sanitized and allow-listed. A nonce would break bookmarkable URLs.
		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : 'index';
		if ( ! in_array( $action, array( 'index', 'config', 'select_sheet' ), true ) ) {
			$action = 'index';
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin screen route. Capability is checked above. Value is sanitized and allow-listed. A nonce would break bookmarkable URLs.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'datasets';
		if ( ! in_array( $tab, array( 'datasets', 'import', 'quickstart' ), true ) ) {
			$tab = 'datasets';
		}
		$active_tab = $tab;

		include YOM_SHEEP_PATH . 'admin/views/header.php';

		echo '<div class="yom-sheep-admin-panel">';
		if ( 'config' === $action ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin screen route. Capability is checked above. Value is sanitized and must be a dataset. A nonce would break bookmarkable URLs.
			$post_id = isset( $_GET['post_id'] ) ? absint( $_GET['post_id'] ) : 0;
			Schema::require_dataset_post( $post_id );
			Config::instance()->render_page( $post_id );
		} elseif ( 'select_sheet' === $action ) {
			$this->render_sheet_select_page();
		} elseif ( 'import' === $tab ) {
			include YOM_SHEEP_PATH . 'admin/views/import.php';
		} elseif ( 'quickstart' === $tab ) {
			include YOM_SHEEP_PATH . 'admin/views/quickstart.php';
		} else {
			include YOM_SHEEP_PATH . 'admin/views/datasets.php';
		}
		echo '</div></div>';
	}

	/**
	 * Handle the POST submission (Step 1: File Upload)
	 */
	public function handle_import() {
		if ( ! isset( $_POST['yom_sheep_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['yom_sheep_nonce'] ) ), 'yom_sheep_import_nonce' ) ) {
			wp_die( esc_html__( 'Security check failed.', 'yet-one-more-sheep' ), 403 );
		}
		Schema::require_manage_cap();

		$replace_id = $this->requested_replace_id();
		if ( ! Core::import_slot_open( Core::count_datasets(), $replace_id > 0 ) ) {
			wp_die( esc_html__( 'Free stores up to 3 datasets. Replace an existing dataset or delete one first.', 'yet-one-more-sheep' ), 400 );
		}

		$original = isset( $_FILES['yom_sheep_file']['name'] ) ? sanitize_file_name( wp_unslash( $_FILES['yom_sheep_file']['name'] ) ) : '';
		if ( '' === $original ) {
			wp_die( esc_html__( 'No file selected.', 'yet-one-more-sheep' ) );
		}

		$upload_error = isset( $_FILES['yom_sheep_file']['error'] ) ? absint( $_FILES['yom_sheep_file']['error'] ) : 0;
		$upload_size  = isset( $_FILES['yom_sheep_file']['size'] ) ? absint( $_FILES['yom_sheep_file']['size'] ) : 0;
		// WordPress does not slash $_FILES[*]['tmp_name']. wp_unslash() would
		// strip backslashes from Windows paths and break is_uploaded_file().
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Raw upload path. is_uploaded_file() below is the check.
		$tmp_name = isset( $_FILES['yom_sheep_file']['tmp_name'] ) && is_string( $_FILES['yom_sheep_file']['tmp_name'] ) ? $_FILES['yom_sheep_file']['tmp_name'] : '';
		$upload_type  = isset( $_FILES['yom_sheep_file']['type'] ) ? sanitize_mime_type( wp_unslash( $_FILES['yom_sheep_file']['type'] ) ) : '';
		$file         = array(
			'name'     => $original,
			'type'     => $upload_type,
			'tmp_name' => $tmp_name,
			'error'    => $upload_error,
			'size'     => $upload_size,
		);

		if ( 0 !== $upload_error ) {
			wp_die( esc_html__( 'Upload failed.', 'yet-one-more-sheep' ) );
		}
		$ext      = strtolower( pathinfo( $original, PATHINFO_EXTENSION ) );

		if ( ! $this->router->is_allowed_extension( $ext ) ) {
			wp_die( esc_html__( 'Unsupported file type. Allowed: CSV, TSV, TXT, XLSX, ODS.', 'yet-one-more-sheep' ), 400 );
		}

		$size = isset( $file['size'] ) ? (int) $file['size'] : 0;
		if ( $size <= 0 || $size > Import_Limits::max_upload_bytes() ) {
			wp_die(
				esc_html(
					sprintf(
						/* translators: %d: max megabytes */
						__( 'File exceeds maximum upload size (%d MB).', 'yet-one-more-sheep' ),
						(int) ceil( Import_Limits::max_upload_bytes() / 1048576 )
					)
				),
				400
			);
		}

		// MIME best-effort check (extension allow-list + content sniff).
		$tmp = isset( $file['tmp_name'] ) ? (string) $file['tmp_name'] : '';
		if ( $tmp === '' || ! is_uploaded_file( $tmp ) ) {
			wp_die( esc_html__( 'Invalid upload.', 'yet-one-more-sheep' ), 400 );
		}
		$check = wp_check_filetype_and_ext( $tmp, $original, array(
			'csv'  => 'text/csv',
			'tsv'  => 'text/tab-separated-values',
			'txt'  => 'text/plain',
			'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
			'ods'  => 'application/vnd.oasis.opendocument.spreadsheet',
		) );
		// Allow if extension is on allow-list even when WP is unsure about MIME for office files.
		if ( ! empty( $check['ext'] ) && ! $this->router->is_allowed_extension( $check['ext'] ) ) {
			wp_die( esc_html__( 'File type not allowed.', 'yet-one-more-sheep' ), 400 );
		}
		if ( ! $this->content_type_allowed( $tmp, $ext ) ) {
			wp_die( esc_html__( 'File content does not match the expected type for this extension.', 'yet-one-more-sheep' ), 400 );
		}

		Import_Session::cleanup_orphans();

		$stored = $this->store_uploaded_sheet( $file );
		if ( is_wp_error( $stored ) ) {
			Core::log( $stored->get_error_message() );
			wp_die( esc_html__( 'Failed to store uploaded file.', 'yet-one-more-sheep' ) );
		}
		$dest       = (string) $stored['file'];
		$token_file = basename( $dest );

		try {
			$importer = $this->router->for_path( $dest );
			$sheets   = $importer->list_sheets( $dest );
			if ( empty( $sheets ) ) {
				$sheets = array( 'Sheet1' );
			}

			if ( count( $sheets ) === 1 && in_array( $ext, array( 'csv', 'tsv', 'txt' ), true ) ) {
				$dataset = $importer->import( $dest, $sheets[0] );
				$post_id = $this->persist_dataset( $dataset, basename( $original ), $replace_id );
				Import_Session::delete_temp_file( $token_file );
				if ( ! $post_id ) {
					wp_die( esc_html__( 'Free stores up to 3 datasets. Replace an existing dataset or delete one first.', 'yet-one-more-sheep' ), 400 );
				}
				wp_safe_redirect( admin_url( 'admin.php?page=yom-sheep&action=config&post_id=' . $post_id ) );
				exit;
			}

			$token = Import_Session::create( $token_file, $sheets, basename( $original ), $ext, $replace_id );
			wp_safe_redirect( admin_url( 'admin.php?page=yom-sheep&action=select_sheet&token=' . rawurlencode( $token ) ) );
			exit;
		} catch ( \Throwable $e ) {
			Import_Session::delete_temp_file( $token_file );
			Core::log( $e->getMessage() );
			wp_die( esc_html__( 'Error reading file.', 'yet-one-more-sheep' ) );
		}
	}

	/**
	 * Render Sheet Selection Page
	 */
	public function render_sheet_select_page() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only continuation of an upload. The token is a per-user import session id, sanitized below, and is not a form mutation.
		$token   = isset( $_GET['token'] ) ? sanitize_text_field( wp_unslash( $_GET['token'] ) ) : '';
		$session = Import_Session::get_for_current_user( $token );

		if ( ! $session ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Session expired or file not found. Please upload again.', 'yet-one-more-sheep' ) . '</p></div>';
			return;
		}

		$sheets        = isset( $session['sheets'] ) ? (array) $session['sheets'] : array();
		$original_name = isset( $session['original_name'] ) ? (string) $session['original_name'] : '';
		?>
		<div class="yom-sheep-sheet-select">
			<h1><?php echo esc_html__( 'Select Worksheet', 'yet-one-more-sheep' ); ?></h1>
			<p>
				<?php
				echo esc_html(
					sprintf(
						/* translators: %s: filename */
						__( 'We found multiple sheets in %s. Please select the one containing your inventory data.', 'yet-one-more-sheep' ),
						$original_name
					)
				);
				?>
			</p>

			<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
				<input type="hidden" name="action" value="yom_sheep_process_sheet">
				<input type="hidden" name="token" value="<?php echo esc_attr( $token ); ?>">
				<?php wp_nonce_field( 'yom_sheep_sheet_nonce', 'yom_sheep_nonce' ); ?>

				<table class="widefat fixed striped" style="max-width: 500px;">
					<tbody>
						<?php foreach ( $sheets as $index => $sheet ) : ?>
							<tr>
								<td>
									<label>
										<input type="radio" name="selected_sheet" value="<?php echo esc_attr( $sheet ); ?>" <?php checked( $index, 0 ); ?>>
										<strong><?php echo esc_html( $sheet ); ?></strong>
									</label>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>

				<p class="submit">
					<input type="submit" class="button button-primary" value="<?php echo esc_attr__( 'Import Selected Sheet', 'yet-one-more-sheep' ); ?>">
				</p>
			</form>
		</div>
		<?php
	}

	/**
	 * Handle Sheet Selection & Processing
	 */
	public function handle_process_sheet() {
		if ( ! isset( $_POST['yom_sheep_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['yom_sheep_nonce'] ) ), 'yom_sheep_sheet_nonce' ) ) {
			wp_die( esc_html__( 'Security check failed.', 'yet-one-more-sheep' ), 403 );
		}
		Schema::require_manage_cap();

		$token          = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';
		$selected_sheet = isset( $_POST['selected_sheet'] ) ? sanitize_text_field( wp_unslash( $_POST['selected_sheet'] ) ) : '';
		$session        = Import_Session::get_for_current_user( $token );

		if ( ! $session ) {
			wp_die( esc_html__( 'Session expired.', 'yet-one-more-sheep' ), 403 );
		}

		$path = Import_Session::resolve_path( $session );
		if ( ! $path ) {
			Import_Session::delete( $token );
			wp_die( esc_html__( 'Import file missing.', 'yet-one-more-sheep' ) );
		}

		$allowed_sheets = isset( $session['sheets'] ) ? array_map(
			static function ( $name ) {
				return sanitize_text_field( (string) $name );
			},
			array_map( 'strval', (array) $session['sheets'] )
		) : array();
		if ( ! in_array( $selected_sheet, $allowed_sheets, true ) ) {
			wp_die( esc_html__( 'Invalid sheet selection.', 'yet-one-more-sheep' ), 400 );
		}

		$replace_id = isset( $session['replace_id'] ) ? absint( $session['replace_id'] ) : 0;
		try {
			$importer = $this->router->for_path( $path );
			$dataset  = $importer->import( $path, $selected_sheet );
			$label    = isset( $session['original_name'] ) ? (string) $session['original_name'] : basename( $path );
			$post_id  = $this->persist_dataset( $dataset, $label, $replace_id );
		} catch ( \Throwable $e ) {
			Import_Session::delete_temp_file( $session['file'] );
			Import_Session::delete( $token );
			Core::log( $e->getMessage() );
			wp_die( esc_html__( 'Error processing spreadsheet.', 'yet-one-more-sheep' ) );
		}

		Import_Session::delete_temp_file( $session['file'] );
		Import_Session::delete( $token );

		if ( ! $post_id ) {
			wp_die( esc_html__( 'Error processing spreadsheet.', 'yet-one-more-sheep' ) );
		}

		wp_safe_redirect( admin_url( 'admin.php?page=yom-sheep&action=config&post_id=' . $post_id ) );
		exit;
	}

	/**
	 * Persist a dataset. A replace id overwrites that post's meta in place.
	 *
	 * @param Dataset $dataset      Dataset.
	 * @param string  $source_label Original filename for the import record.
	 * @param int     $replace_id   Existing dataset to overwrite, or 0.
	 * @return int|false Post ID.
	 */
	private function persist_dataset( Dataset $dataset, $source_label, $replace_id = 0 ) {
		$replace_id = absint( $replace_id );
		$replacing  = $replace_id > 0 && get_post_type( $replace_id ) === 'yom_sheep_dataset';
		if ( ! $replacing && ! Core::import_slot_open( Core::count_datasets(), false ) ) {
			return false;
		}

		if ( $replacing ) {
			$post_id = $replace_id;
		} else {
			$sheet   = is_string( $dataset->sheet_name ) && $dataset->sheet_name !== '' ? $dataset->sheet_name : 'Sheet';
			$sheet   = str_replace( array( "\r", "\n", "\0" ), ' ', wp_strip_all_tags( $sheet ) );
			$post_id = wp_insert_post(
				array(
					'post_title'  => 'Dataset - ' . $sheet . ' - ' . gmdate( 'Y-m-d H:i:s' ),
					'post_type'   => 'yom_sheep_dataset',
					'post_status' => 'private',
				),
				true
			);
			if ( is_wp_error( $post_id ) || ! $post_id ) {
				return false;
			}
		}

		update_post_meta( $post_id, '_yom_sheep_data', Schema::native_for_post_meta( $dataset->rows ) );
		update_post_meta( $post_id, '_yom_sheep_headers', Schema::native_for_post_meta( $dataset->headers ) );
		update_post_meta(
			$post_id,
			'_yom_sheep_import_meta',
			Schema::native_for_post_meta(
				array(
					'format'       => $dataset->format,
					'sheet_name'   => (string) $dataset->sheet_name,
					'source_label' => sanitize_file_name( $source_label ),
					'row_count'    => $dataset->row_count(),
					'column_count' => $dataset->column_count(),
					'imported_at'  => gmdate( 'c' ),
				)
			)
		);

		$status = (string) get_post_meta( $post_id, '_yom_sheep_status', true );
		if ( 'published' !== $status && 'staged' !== $status ) {
			update_post_meta( $post_id, '_yom_sheep_status', 'staged' );
		}

		return (int) $post_id;
	}

	/**
	 * @return void
	 */
	public function handle_publish() {
		if ( ! isset( $_POST['yom_sheep_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['yom_sheep_nonce'] ) ), 'yom_sheep_publish_dataset' ) ) {
			wp_die( esc_html__( 'Security check failed.', 'yet-one-more-sheep' ), 403 );
		}
		Schema::require_manage_cap();
		$post_id = isset( $_POST['post_id'] ) ? absint( wp_unslash( $_POST['post_id'] ) ) : 0;
		Schema::require_dataset_post( $post_id );
		Core::publish_dataset( $post_id );
		$this->redirect_datasets();
	}

	/**
	 * @return void
	 */
	public function handle_unpublish() {
		if ( ! isset( $_POST['yom_sheep_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['yom_sheep_nonce'] ) ), 'yom_sheep_unpublish_dataset' ) ) {
			wp_die( esc_html__( 'Security check failed.', 'yet-one-more-sheep' ), 403 );
		}
		Schema::require_manage_cap();
		$post_id = isset( $_POST['post_id'] ) ? absint( wp_unslash( $_POST['post_id'] ) ) : 0;
		Schema::require_dataset_post( $post_id );
		Core::unpublish_dataset( $post_id );
		$this->redirect_datasets();
	}

	/**
	 * @return void
	 */
	public function handle_delete() {
		if ( ! isset( $_POST['yom_sheep_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['yom_sheep_nonce'] ) ), 'yom_sheep_delete_dataset' ) ) {
			wp_die( esc_html__( 'Security check failed.', 'yet-one-more-sheep' ), 403 );
		}
		Schema::require_manage_cap();
		$post_id = isset( $_POST['post_id'] ) ? absint( wp_unslash( $_POST['post_id'] ) ) : 0;
		Schema::require_dataset_post( $post_id );
		Core::delete_dataset( $post_id );
		$this->redirect_datasets();
	}

	/**
	 * @return void
	 */
	private function redirect_datasets() {
		wp_safe_redirect( admin_url( 'admin.php?page=yom-sheep&tab=datasets' ) );
		exit;
	}

	/**
	 * Posted replace target, or 0 when it is not a dataset.
	 *
	 * @return int
	 */
	private function requested_replace_id() {
		if ( ! isset( $_POST['yom_sheep_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['yom_sheep_nonce'] ) ), 'yom_sheep_import_nonce' ) ) {
			return 0;
		}
		$replace_id = isset( $_POST['replace_dataset_id'] ) ? absint( wp_unslash( $_POST['replace_dataset_id'] ) ) : 0;
		if ( $replace_id < 1 || get_post_type( $replace_id ) !== 'yom_sheep_dataset' ) {
			return 0;
		}
		return $replace_id;
	}

	/**
	 * Store the upload under uploads/yom-sheep-temp/ via wp_handle_upload().
	 *
	 * @param array $file One $_FILES entry.
	 * @return array|\WP_Error
	 */
	private function store_uploaded_sheet( array $file ) {
		$mimes     = $this->sheet_mimes();
		$overrides = array(
			'test_form'                => false,
			'test_type'                => false,
			'mimes'                    => $mimes,
			'unique_filename_callback' => static function ( $dir, $name, $ext ) {
				unset( $dir, $name );
				$suffix = is_string( $ext ) ? $ext : '';
				return 'ys_' . bin2hex( random_bytes( 8 ) ) . $suffix;
			},
		);
		// Create the temp directory before the filter is added. The filter must not
		// call wp_upload_dir(), because that applies upload_dir and would recurse.
		Import_Session::temp_dir();
		add_filter( 'upload_dir', array( $this, 'scope_temp_upload_dir' ) );
		add_filter( 'upload_mimes', array( $this, 'allow_sheet_mimes' ) );
		try {
			$result = wp_handle_upload( $file, $overrides );
		} finally {
			remove_filter( 'upload_dir', array( $this, 'scope_temp_upload_dir' ) );
			remove_filter( 'upload_mimes', array( $this, 'allow_sheet_mimes' ) );
		}
		if ( ! is_array( $result ) || ! empty( $result['error'] ) || empty( $result['file'] ) ) {
			$message = is_array( $result ) && ! empty( $result['error'] ) ? (string) $result['error'] : 'upload failed';
			return new \WP_Error( 'yom_sheep_upload', $message );
		}
		$base = basename( (string) $result['file'] );
		if ( ! preg_match( '/^ys_[a-f0-9]{16}\.[a-z0-9]+$/i', $base ) ) {
			Import_Session::delete_temp_file( $base );
			return new \WP_Error( 'yom_sheep_upload', 'unexpected stored name' );
		}
		$stored_dir = realpath( dirname( (string) $result['file'] ) );
		$temp_dir   = realpath( Import_Session::temp_dir() );
		if ( false === $stored_dir || false === $temp_dir || $stored_dir !== $temp_dir ) {
			if ( is_string( $result['file'] ) && is_file( $result['file'] ) ) {
				wp_delete_file( $result['file'] );
			}
			return new \WP_Error( 'yom_sheep_upload', 'unexpected stored directory' );
		}
		return $result;
	}

	/**
	 * @param array $dirs Upload dir parts.
	 * @return array
	 */
	public function scope_temp_upload_dir( $dirs ) {
		if ( ! is_array( $dirs ) ) {
			$dirs = array();
		}
		$base            = isset( $dirs['basedir'] ) ? (string) $dirs['basedir'] : '';
		$dirs['subdir']  = '/yom-sheep-temp';
		$dirs['path']    = $base === '' ? '' : trailingslashit( $base ) . 'yom-sheep-temp';
		$dirs['url']     = trailingslashit( (string) ( $dirs['baseurl'] ?? '' ) ) . 'yom-sheep-temp';
		return $dirs;
	}

	/**
	 * @param array $mimes Existing mime map.
	 * @return array
	 */
	public function allow_sheet_mimes( $mimes ) {
		unset( $mimes );
		return $this->sheet_mimes();
	}

	/**
	 * @return array<string, string>
	 */
	private function sheet_mimes() {
		return array(
			'csv'  => 'text/csv',
			'tsv'  => 'text/tab-separated-values',
			'txt'  => 'text/plain',
			'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
			'ods'  => 'application/vnd.oasis.opendocument.spreadsheet',
		);
	}

	/**
	 * Text formats must look like text. XLSX and ODS must be ZIP containers.
	 * Missing fileinfo fails closed onto magic bytes. It does not trust the extension alone.
	 *
	 * @param string $tmp_path  Uploaded temp path.
	 * @param string $extension Lowercase extension.
	 * @return bool
	 */
	private function content_type_allowed( $tmp_path, $extension ) {
		if ( ! is_file( $tmp_path ) || ! is_readable( $tmp_path ) ) {
			return false;
		}
		$mime = $this->sniff_mime( $tmp_path );
		if ( null === $mime ) {
			return $this->magic_bytes_allowed( $tmp_path, $extension );
		}
		$text_mimes = array(
			'text/plain',
			'text/csv',
			'application/csv',
			'text/tab-separated-values',
			'text/x-csv',
			'application/x-csv',
			'application/octet-stream',
			'inode/x-empty',
		);
		$zip_mimes  = array(
			'application/zip',
			'application/x-zip-compressed',
			'application/octet-stream',
			'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
			'application/vnd.oasis.opendocument.spreadsheet',
		);
		if ( in_array( $extension, array( 'csv', 'tsv', 'txt' ), true ) ) {
			return in_array( $mime, $text_mimes, true );
		}
		if ( in_array( $extension, array( 'xlsx', 'ods' ), true ) ) {
			return in_array( $mime, $zip_mimes, true );
		}
		return false;
	}

	/**
	 * @param string $path File path.
	 * @return string|null MIME, or null when fileinfo cannot answer.
	 */
	private function sniff_mime( $path ) {
		if ( ! function_exists( 'finfo_open' ) ) {
			return null;
		}
		$finfo = finfo_open( FILEINFO_MIME_TYPE );
		if ( ! $finfo ) {
			return null;
		}
		$mime = strtolower( (string) finfo_file( $finfo, $path ) );
		finfo_close( $finfo );
		return $mime === '' ? null : $mime;
	}

	/**
	 * @param string $path      File path.
	 * @param string $extension Lowercase extension.
	 * @return bool
	 */
	private function magic_bytes_allowed( $path, $extension ) {
		// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fopen, WordPress.WP.AlternativeFunctions.file_system_operations_fread, WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Bounded magic-byte scan. WP_Filesystem reads the whole file and cannot stream a NUL/PK check.
		$handle = fopen( $path, 'rb' );
		if ( ! $handle ) {
			return false;
		}
		$bytes = fread( $handle, 8 );
		if ( in_array( $extension, array( 'xlsx', 'ods' ), true ) ) {
			fclose( $handle );
			if ( ! is_string( $bytes ) ) {
				return false;
			}
			return str_starts_with( $bytes, "PK\x03\x04" )
				|| str_starts_with( $bytes, "PK\x05\x06" )
				|| str_starts_with( $bytes, "PK\x07\x08" );
		}
		if ( ! in_array( $extension, array( 'csv', 'tsv', 'txt' ), true ) ) {
			fclose( $handle );
			return false;
		}
		$clean = is_string( $bytes ) && ! str_contains( $bytes, "\0" );
		while ( $clean && ! feof( $handle ) ) {
			$chunk = fread( $handle, 8192 );
			if ( ! is_string( $chunk ) || str_contains( $chunk, "\0" ) ) {
				$clean = false;
			}
		}
		fclose( $handle );
		// phpcs:enable WordPress.WP.AlternativeFunctions.file_system_operations_fopen, WordPress.WP.AlternativeFunctions.file_system_operations_fread, WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		return $clean;
	}
}
