<?php

namespace Clickwhale\Admin;

use Clickwhale\Helpers\Helper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

abstract class Clickwhale_Instance_Edit {

	/**
	 * Instance type as plural e.g. "links", "linkpages", "tracking_codes"
	 *
	 * @var string
	 * @since 1.6.0
	 */
	public string $instance_plural;

	/**
	 * Instance type as single e.g. "link", "linkpage", "tracking_code"
	 *
	 * @var string
	 * @since 1.6.0
	 */
	public string $instance_single;

	/**
	 * Instance title e.g. "Link Page", "Tracking Code"
	 *
	 * @var string
	 */
	public string $instance_title;

	/**
	 * @var string
	 */
	private string $page;

	public function __construct( string $instance_plural, string $instance_single, string $instance_title ) {
		$this->instance_plural = $instance_plural;
		$this->instance_single = $instance_single;
		$this->instance_title  = $instance_title;
		$this->page            = CLICKWHALE_SLUG . '-edit-' . str_replace( '_', '-', $this->instance_single );
		add_action( "admin_post_save_update_clickwhale_$this->instance_single", array( $this, 'handle_save_update' ) );

		if ( ! empty( $_GET['page'] ) && sanitize_key( $_GET['page'] ) === $this->page ) {
			add_action( 'admin_print_footer_scripts', array( $this, 'admin_scripts' ) );
		}

		add_filter( 'admin_title', array( $this, 'set_edit_page_title' ), 10, 2 );
	}

	/**
	 * Default values for the instance
	 *
	 * @return array
	 * @since 1.6.0
	 */
	abstract public function get_defaults(): array;

	/**
	 * Save or update an instance
	 *
	 * Only called through handle_save_update(), which checks access and the nonce first.
	 *
	 * @return mixed
	 * @since 1.6.0
	 */
	abstract public function save_update();

	/**
	 * Nonce action of the edit form
	 *
	 * @return string
	 * @since 2.8.4
	 */
	public function get_nonce_action(): string {
		return 'save_update_clickwhale_' . $this->instance_single;
	}

	/**
	 * Capability needed on top of ClickWhale access to save this instance
	 *
	 * @return string Empty if ClickWhale access is enough
	 * @since 2.8.4
	 */
	public function get_save_capability(): string {
		return '';
	}

	/**
	 * Whether the current user may save this instance
	 *
	 * @return bool
	 * @since 2.8.4
	 */
	public function current_user_can_save(): bool {
		if ( ! clickwhale()->user->is_current_user_role_access_granted() ) {
			return false;
		}

		$capability = $this->get_save_capability();

		return '' === $capability || current_user_can( $capability );
	}

	/**
	 * admin-post handler: check access and nonce, then save
	 *
	 * admin_post_* fires for every logged-in user, so this is the only gate.
	 *
	 * @return void
	 * @since 2.8.4
	 */
	public function handle_save_update(): void {
		if ( ! $this->current_user_can_save() ) {
			wp_die(
				esc_html__( 'Sorry, you are not allowed to do that.', 'clickwhale' ),
				esc_html__( 'Error', 'clickwhale' ),
				array( 'response' => 403 )
			);
		}

		check_admin_referer( $this->get_nonce_action() );

		$this->check_limit();
		$this->save_update();
	}

	/**
	 * Refuse to create an item when the limit is reached
	 *
	 * The edit screen hides the form at the limit, but the form handler has to check too.
	 *
	 * @return void
	 * @since 2.8.5
	 */
	protected function check_limit(): void {
		$helper = 'Clickwhale\\Helpers\\' . $this->to_helper_classname( $this->instance_plural );
		$id     = isset( $_POST['id'] ) ? intval( $_POST['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in handle_save_update().

		if ( $id && ! empty( call_user_func( [ $helper, 'get_by_id' ], $id ) ) ) {
			return;
		}

		call_user_func( [ $helper, 'get_limitation_error' ], 0 );
	}

	/**
	 * JS for the current page
	 *
	 * @return void
	 * @since 1.6.0
	 */
	abstract public function admin_scripts(): void;

	/**
	 * Convert an underscored plural name to a PascalCase helper class name.
	 * e.g. "tracking_codes" → "Tracking_Codes_Helper"
	 *
	 * @param string $name
	 *
	 * @return string
	 * @since 1.8.0
	 */
	protected function to_helper_classname( string $name ): string {
		return ucwords( $name . '_Helper', '_' );
	}

	/**
	 * Get the current instance
	 *
	 * @param $request
	 *
	 * @return array
	 * @since 1.6.0
	 */
	public function get_item( $request ): array {
		if ( ! is_numeric( $request['id'] ) ) {
			$this->no_item();
		}

		if ( empty( $request['id'] ) ) {
			return apply_filters( "clickwhale_{$this->instance_single}_defaults", $this->get_defaults() );
		}

		// get data by id
		$helper = $this->to_helper_classname( $this->instance_plural );
		$item = call_user_func(
			array( "Clickwhale\\Helpers\\" . $helper, 'get_by_id' ),
			intval( $request['id'] )
		);

		// if link with id doesn't exist
		if ( ! $item ) {
			$this->no_item();
		}

		return $item;
	}

	/**
	 * Message if id wasn't found
	 *
	 * @return void
	 * @since 1.6.0
	 */
	protected function no_item(): void {
		wp_die(
			esc_html__( 'You attempted to edit an item that does not exist. Perhaps it was deleted?', 'clickwhale' ),
			esc_html__( 'Error', 'clickwhale' ),
			array(
				'link_text' => esc_html__( 'Back', 'clickwhale' )
			)
		);
	}

	/**
	 * Set transient for saved/updated item for the message
	 *
	 * @param string $id
	 * @param string $value
	 *
	 * @return void
	 * @since 1.6.0
	 */
	protected function set_transient( string $id, string $value ): void {
		set_transient( sanitize_key( $this->instance_single . '-' . $id ), esc_html( $value ), 15 ); // 15 seconds
	}

	/**
	 * Show message after save or update item
	 *
	 * @param string $id
	 *
	 * @return void
	 * @since 1.6.0
	 */
	public function show_message( string $id ): void {
		if ( empty( $id ) ) {
			return;
		}

		$transient = get_transient( "$this->instance_single-$id" );

		if ( empty( $transient ) ) {
			return;
		}

		if ( $transient === 'added' ) {
			echo '<div class="updated"><p>';
			printf(
			/* translators: %s: item title */
				esc_html__( '%s was successfully saved', 'clickwhale' ),
				esc_html( __( $this->instance_title, 'clickwhale' ) )
			);
			echo '</p></div>';

		} elseif ( $transient === 'updated' ) {
			echo '<div class="updated"><p>';
			printf(
			/* translators: %s: item title */
				esc_html__( '%s was successfully updated', 'clickwhale' ),
				esc_html( __( $this->instance_title, 'clickwhale' ) )
			);
			echo '</p></div>';
		}

		delete_transient( "$this->instance_single-$id" );
	}

	/**
	 * Set the admin page title (Edit instance)
	 *
	 * @param string $admin_title
	 * @param string $title
	 *
	 * @return string
	 * @since 1.6.0
	 */
	public function set_edit_page_title( string $admin_title, string $title ): string {
		$current_page = ! empty( $_GET['page'] ) ? sanitize_key( $_GET['page'] ) : '';
		if ( $current_page !== $this->page ) {
			return $admin_title;
		}

		$id_raw = filter_input( INPUT_GET, 'id', FILTER_SANITIZE_NUMBER_INT );
		$id     = $id_raw ? intval( $id_raw ) : 0;
		if ( empty( $id ) ) {
			return $admin_title;
		}

		$item = $this->get_item( array( 'id' => $id ) );

		return sprintf(
		       /* translators: %1$s: item title, %2$s: instance title (e.g. Link Page, Category) */
			       __( 'Edit "%1$s" %2$s', 'clickwhale' ),
			       esc_html( wp_unslash( $item['title'] ) ),
			       __( $this->instance_title, 'clickwhale' )
		       ) . str_replace( $title, '', $admin_title );
	}
}
