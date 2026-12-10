<?php
/** @var array $field @var array $rows @var array $defaults */
if ( ! defined( 'ABSPATH' ) ) { exit; }
?>
<div class="sp-breakpoint-settings sp-acf-component" data-sp-breakpoint-settings data-defaults="<?php echo esc_attr( wp_json_encode( $defaults ) ); ?>">
    <input type="hidden" name="<?php echo esc_attr( ( $field['prefix'] ?? '' ) . '[responsive_breakpoints]' ); ?>" value="<?php echo esc_attr( wp_json_encode( $rows ) ); ?>" data-sp-breakpoints-value>
    <table class="widefat sp-breakpoint-settings__table">
        <thead><tr><th scope="col"><?php esc_html_e( 'Tab name', 'acf' ); ?></th><th scope="col"><?php esc_html_e( 'Below, px', 'acf' ); ?></th><th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'acf' ); ?></span></th></tr></thead>
        <tbody data-sp-breakpoint-rows>
            <tr class="sp-breakpoint-settings__desktop"><td><?php esc_html_e( 'Desktop', 'acf' ); ?></td><td colspan="2"><?php esc_html_e( 'Above all breakpoints', 'acf' ); ?></td></tr>
            <?php foreach ( $rows as $row ) : ?>
                <tr data-sp-breakpoint-row data-key="<?php echo esc_attr( $row['key'] ); ?>">
                    <td><input type="text" value="<?php echo esc_attr( $row['label'] ); ?>" aria-label="<?php esc_attr_e( 'Tab name', 'acf' ); ?>" data-sp-breakpoint-label></td>
                    <td><input type="number" min="1" max="9999" step="0.01" value="<?php echo esc_attr( (string) $row['below'] ); ?>" aria-label="<?php esc_attr_e( 'Below, px', 'acf' ); ?>" data-sp-breakpoint-width></td>
                    <td><button type="button" class="button-link-delete" aria-label="<?php echo esc_attr( sprintf( __( 'Remove %s breakpoint', 'acf' ), $row['label'] ) ); ?>" data-sp-breakpoint-remove><?php esc_html_e( 'Remove', 'acf' ); ?></button></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <div class="sp-breakpoint-settings__actions">
        <button type="button" class="button button-secondary" data-sp-breakpoint-add><?php esc_html_e( 'Add breakpoint', 'acf' ); ?></button>
        <button type="button" class="button-link" data-sp-breakpoint-reset><?php esc_html_e( 'Restore defaults', 'acf' ); ?></button>
    </div>
    <p class="description" data-sp-breakpoint-description><?php esc_html_e( 'Tabs sort by width. Renaming or removing a tab keeps its saved media.', 'acf' ); ?></p>
    <p class="sp-breakpoint-settings__error" role="status" data-sp-breakpoint-error hidden></p>
</div>
