<?php
/**
 * Template Name: Journeys Admin Page
 */

$journey_id = get_query_var( 'dt_journey_id' );

$post_settings = DT_Posts::get_post_settings( 'journeys' );
$field_options = isset( $post_settings['fields'] ) ? $post_settings['fields'] : [];

$stage_settings = DT_Posts::get_post_settings( 'journey_stages' );
$stage_fields = isset( $stage_settings['fields'] ) ? $stage_settings['fields'] : [];

if ( empty( $journey_id ) ) {
    $journey = [
        'post_type' => 'journeys',
        'stages'    => []
    ];
} else {
    $journey = DT_Posts::get_post( 'journeys', $journey_id );

    if ( empty( $journey ) || is_wp_error( $journey ) ) {
        global $wp_query;
        $wp_query->set_404();
        status_header( 404 );
        include get_404_template();
        exit;
    }
}

$stages = [];
$p2p_type = 'journeys_to_stages';

foreach ( $journey['stages'] ?? [] as $connected_stage ) {
    $stage_id = $connected_stage['ID'];
    $stage = DT_Posts::get_post( 'journey_stages', $stage_id );

    if ( ! is_wp_error( $stage ) && ! empty( $stage ) ) {
        $p2p_ids = p2p_get_connections( $p2p_type, array(
            'from'   => $journey_id,
            'to'     => $stage_id,
            'fields' => 'p2p_id',
        ) );

        $p2p_id = !empty( $p2p_ids ) ? (int) $p2p_ids[0] : false;

        $order_val = $p2p_id ? p2p_get_meta( $p2p_id, 'stage_order', true ) : 0;

        $stage['stage_order'] = (int) $order_val;
        $stages[] = $stage;
    }
}

// Sort stages by their contextual order
usort( $stages, function ( $a, $b ) {
    return ( $a['stage_order'] ?? 0 ) <=> ( $b['stage_order'] ?? 0 );
} );

foreach ( $stages as &$stage ) {
    foreach ( $stage_fields as $field_key => $field_config ) {
        $field_type = $field_config['type'] ?? '';

        if ( in_array( $field_type, [ 'connection', 'user_select', 'multi_select' ], true ) && ! empty( $stage[ $field_key ] ) ) {
            if ( is_array( $stage[ $field_key ] ) ) {
                foreach ( $stage[ $field_key ] as &$item ) {
                    if ( is_array( $item ) ) {
                        $item['id'] = $item['id'] ?? $item['ID'] ?? 0;
                        $item['label'] = $item['label'] ?? $item['name'] ?? $item['post_title'] ?? '';
                        $item['link'] = $item['link'] ?? $item['permalink'] ?? '';
                    }
                }
            }
        }
    }
}
unset( $stage );

add_action( 'wp_enqueue_scripts', function () use ( $journey, $stage_fields, $field_options, $stages ) {
    $stage_js_fields = array_map( function( $field ) {
        return $field['type'] ?? 'text';
    }, $stage_fields );

    $journey_js_fields = array_map( function( $field ) {
        return $field['type'] ?? 'text';
    }, $field_options );

    wp_localize_script( 'journey_details_js', 'dtJourneyData', [
        'journeysBaseUrl' => site_url( '/admin/journeys/' ),
        'journeyName'     => $journey['name'] ?? $journey['post_title'] ?? 'Unknown Journey',
        'stages'          => $stages,
        'stageFields'     => $stage_js_fields,
        'journeyFields'   => $journey_js_fields,
        'i18n'            => [
            'continue' => __( 'Save & Continue', 'disciple_tools' ),
            'add_new'  => __( 'Save & Add New', 'disciple_tools' ),
            'go_back'  => __( 'Save & Go Back', 'disciple_tools' )
        ]
    ] );
}, 99 );

get_header();

?>

<!-- List Section -->
<div id="content" class="grid-container journey-content" style="min-height: 80vh;">
    <div class="title-row title">
        <button class="link-button bold-title" onclick="go_back()">
            <dt-icon icon="mdi:chevron-left"></dt-icon>
            <?php esc_html_e( 'Journeys', 'disciple_tools' ); ?>
        </button>
        <?php if ( ! empty( $journey_id ) ) : ?>
            <div class="more-actions-wrapper" id="journey-more-menu-wrapper">
                <button class="link-button bold-title" id="more-actions-btn" type="button" onclick="toggle_more_menu(event)" >
                    <dt-icon icon="mdi:dots-vertical"></dt-icon>
                </button>
                <div class="more-actions-menu" id="journey-more-menu">
                    <button type="button" class="more-action-item" onclick="duplicate_journey(<?php echo esc_js( $journey_id ); ?>)">
                        <dt-icon icon="mdi:content-copy"></dt-icon>
                        <span><?php esc_html_e( 'Duplicate Journey', 'disciple_tools' ); ?></span>
                    </button>
                    <button type="button" class="more-action-item danger" onclick="delete_journey(<?php echo esc_js( $journey_id ); ?>)">
                        <dt-icon icon="mdi:trash-can-outline"></dt-icon>
                        <span><?php esc_html_e( 'Delete Journey', 'disciple_tools' ); ?></span>
                    </button>
                </div>
            </div>
        <?php endif; ?>
    </div>
    <h1 class="journey-title">
        <?php echo esc_html( $journey['name'] ?? '' ) ?>
    </h1>
    <?php
    $subscript_parts = [];
    $categories = $journey['journey_category'] ?? [];
    foreach ( $categories as $category ) {
        $subscript_parts[] = esc_html( $category );
    }
    if ( ! empty( $journey['is_sequential'] ) ) {
        $subscript_parts[] = esc_html__( 'Sequential', 'disciple_tools' );
    }
    ?>
    <p class="journey-subscript">
        <?php echo esc_html( implode( ' · ', $subscript_parts ) ); ?>
    </p>
    <div class="mobile-button-container">
        <button class="mobile-button active" data-view="details">
            <?php esc_html_e( 'Details', 'disciple_tools' ); ?>
        </button>
        <button class="mobile-button" data-view="stages">
            <span><?php esc_html_e( 'Stages', 'disciple_tools' ); ?></span>
            <span class="stage-count-icon" id="stage-count"><?php echo esc_html( count( $stages ) ); ?></span>
        </button>
    </div>
    <div class="slider-viewport">
        <div id="slider-track" class="grid-x grid-margin-x mobile-view--details">
            <section id="section-journey-details" class="medium-7 small-12 cell">
                <div class="bordered-box">
                    <span class="error-text" id="journey-detail-error" style="display: none;"></span>
                    <div class="title-row">
                    <h6 class="journey-header"><?php esc_html_e( 'Journey Details', 'disciple_tools' ); ?></h6>
                        <?php if ( empty( $journey_id ) ) : ?>
                            <div class="split-button-wrapper" id="save-split-button">
                                <button type="submit" form="journey-form" class="button split-main-btn" id="save-btn">
                                    <span id="top-btn-label"><?php esc_html_e( 'Save & Go Back', 'disciple_tools' ); ?></span>
                                </button>
                                <button class="button split-toggle-btn" type="button" onclick="toggle_save_dropdown(event)">
                                    <dt-icon icon="mdi:chevron-down" id="top-icon"></dt-icon>
                                </button>
                                <div class="split-dropdown-menu top" id="save-dropdown-top">
                                    <button type="button" class="dropdown-item" onclick="select_save_mode('continue')">
                                        <?php esc_html_e( 'Save & Continue', 'disciple_tools' ); ?>
                                    </button>
                                    <button type="button" class="dropdown-item" onclick="select_save_mode('add_new')">
                                        <?php esc_html_e( 'Save & Add New', 'disciple_tools' ); ?>
                                    </button>
                                    <button type="button" class="dropdown-item" onclick="select_save_mode('go_back')">
                                        <?php esc_html_e( 'Save & Go Back', 'disciple_tools' ); ?>
                                    </button>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                    <form id="journey-form" onsubmit="save_journey(event)">
                        <div class="margin-top-1 fields-container">
                            <?php

                            foreach ( $field_options as $field_key => $field ) {

                                if ( !isset( $field['tile'] ) || $field_key === 'stages' ) {
                                    continue;
                                }

                                if ( ! array_key_exists( $field_key, $journey ) ) {

                                    $array_types = [ 'tags', 'multi_select', 'connection', 'user_select' ];

                                    if ( isset( $field['type'] ) && in_array( $field['type'], $array_types, true ) ) {
                                        $journey[ $field_key ] = [];
                                    } elseif ( isset( $field['type'] ) && $field['type'] === 'key_select' ) {
                                        $journey[ $field_key ] = [ 'key' => '' ];
                                    } else {
                                        $journey[ $field_key ] = '';
                                    }
                                }

                                $is_required = ! empty( $field['required'] ) ? true : false;
                                $display_settings = $field_options;
                                $display_settings[ $field_key ]['required'] = $is_required;

                                render_field_for_display( $field_key, $display_settings, $journey, true, true, 'journey_', [] );
                            }
                            ?>
                        </div>
                    </form>
                    <div class="button-container">
                        <?php if ( ! empty( $journey_id ) ) : ?>
                            <button class="button button-delete mobile-hide" onclick="delete_journey(<?php echo esc_js( $journey_id ); ?>)">
                                <?php esc_html_e( 'Delete Journey', 'disciple_tools' ); ?>
                            </button>
                        <?php else : ?>
                            <div class="split-button-wrapper" id="save-split-button">
                                <button type="submit" form="journey-form" class="button split-main-btn" id="save-btn">
                                    <span id="bottom-btn-label"><?php esc_html_e( 'Save & Go Back', 'disciple_tools' ); ?></span>
                                </button>
                                <button class="button split-toggle-btn" type="button" onclick="toggle_save_dropdown(event)">
                                    <dt-icon icon="mdi:chevron-down" id="bottom-icon"></dt-icon>
                                </button>
                                <div class="split-dropdown-menu bottom" id="save-dropdown-bottom">
                                    <button type="button" class="dropdown-item" onclick="select_save_mode('continue')">
                                        <?php esc_html_e( 'Save & Continue', 'disciple_tools' ); ?>
                                    </button>
                                    <button type="button" class="dropdown-item" onclick="select_save_mode('add_new')">
                                        <?php esc_html_e( 'Save & Add New', 'disciple_tools' ); ?>
                                    </button>
                                    <button type="button" class="dropdown-item" onclick="select_save_mode('go_back')">
                                        <?php esc_html_e( 'Save & Go Back', 'disciple_tools' ); ?>
                                    </button>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </section>
            <section id="section-stages-list" class="medium-5 small-12 cell">
                <div class="stage-container">
                    <span class="error-text" id="stage-list-error" style="display: none;"></span>
                    <div class="stage-title-row">
                        <div class="stage-list-header" id="stage-list-header">
                            <h6 class="journey-header"><?php esc_html_e( 'Stages', 'disciple_tools' ); ?></h6>
                        </div>
                        <button class="button" onclick="edit_stage()">
                            <?php esc_html_e( 'Add Stage', 'disciple_tools' ); ?>
                        </button>
                    </div>
                    <div class="mobile-stage-header" id="mobile-stage-header">
                        <p class="stage-help-text">
                            <dt-icon icon="mdi:drag-vertical"></dt-icon>
                            <?php esc_html_e( 'Drag to reorder, or use', 'disciple_tools' ); ?>
                            <dt-icon icon="mdi:dots-vertical"></dt-icon>
                            <dt-icon icon="mdi:chevron-right"></dt-icon>
                            <?php esc_html_e( 'Move up / down', 'disciple_tools' ); ?>
                        </p>
                    </div>
                    <div>
                        <div id="no-stages-text" class="margin-top-1 mobile-hide">
                            <?php esc_html_e( 'No journey stages created.', 'disciple_tools' ); ?>
                            <button class="link-button inline" onclick="edit_stage()"><?php esc_html_e( 'Add Stage', 'disciple_tools' ); ?></button>
                        </div>
                        <ul id="stage-list">
                            <?php foreach ( $stages as $index => $stage ) { ?>
                            <li id="stage-<?php echo esc_attr( $stage['ID'] ); ?>" data-id="<?php echo esc_attr( $stage['ID'] ); ?>">
                                <div class="item-details">
                                    <dt-icon class="drag-handle" icon="mdi:drag-vertical"></dt-icon>
                                    <span class="stage-count-icon stage-number mobile-only"><?php echo esc_html( $index + 1 ); ?></span>
                                    <div class="stage-data">
                                        <div class="stage-name" id="stage-name-<?php echo esc_attr( $stage['ID'] ); ?>">
                                            <?php echo esc_html( $stage['name'] ); ?>
                                        </div>
                                        <div class="stage-description" id="stage-description-<?php echo esc_attr( $stage['ID'] ); ?>">
                                            <?php echo esc_html( $stage['description'] ?? '' ); ?>
                                        </div>
                                        <div id="stage-fields-<?php echo esc_attr( $stage['ID'] ); ?>">
                                            <div class="mobile-hide" id="desktop-fields-<?php echo esc_attr( $stage['ID'] ); ?>">
                                                <?php echo 'Links: ' . esc_html( count( $stage['links'] ?? [] ) ) . ' Attachments: ' . esc_html( count( $stage['attachments'] ?? [] ) ) . ' Related Fields: ' . esc_html( count( $stage['related_fields'] ?? [] ) ); ?>
                                            </div>
                                            <div class="stage-fields mobile-only">
                                                <div>
                                                    <dt-icon icon="mdi:link"></dt-icon>
                                                    <span id="mobile-links-<?php echo esc_attr( $stage['ID'] ); ?>">
                                                        <?php echo esc_html( count( $stage['links'] ?? [] ) ); ?>
                                                    </span>
                                                </div>
                                                <div>
                                                    <dt-icon icon="mdi:paperclip"></dt-icon>
                                                    <span id="mobile-attachments-<?php echo esc_attr( $stage['ID'] ); ?>">
                                                        <?php echo esc_html( count( $stage['attachments'] ?? [] ) ); ?>
                                                    </span>
                                                </div>
                                                <div>
                                                    <dt-icon icon="mdi:format-list-bulleted"></dt-icon>
                                                    <span id="mobile-related-<?php echo esc_attr( $stage['ID'] ); ?>">
                                                        <?php echo esc_html( count( $stage['related_fields'] ?? [] ) ); ?>
                                                    </span>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    <button class="stage-menu mobile-only" type="button" onclick="openActionsMenu(event, <?php echo esc_js( $stage['ID'] ); ?>)" >
                                        <dt-icon icon="mdi:dots-vertical"></dt-icon>
                                    </button>
                                </div>
                                <div class="stage-actions">
                                    <button class="icon-btn" onclick="edit_stage(<?php echo esc_js( $stage['ID'] ); ?>)"><dt-icon icon="mdi:edit"></dt-icon></button>
                                    <button class="icon-btn" onclick="delete_stage(<?php echo esc_js( $stage['ID'] ); ?>)"><dt-icon icon="mdi:delete"></dt-icon></button>
                                </div>
                            </li>
                                <?php
                            }
                            ?>
                        </ul>
                        <div class="mobile-only">
                            <button class="button mobile-add-button" onclick="edit_stage()">
                                <dt-icon icon="mdi:plus"></dt-icon>
                                <?php esc_html_e( 'Add Stage', 'disciple_tools' ); ?>
                            </button>
                        </div>
                    </div>
                </div>
            </section>
            <section id="section-edit-stage" class="medium-7 small-12 cell">
                <div class="bordered-box">
                    <span class="error-text" id="stage-detail-error" style="display: none;"></span>
                    <div class="title-row">
                        <h6 id="edit-section-title" class="journey-header"><?php esc_html_e( 'Edit Stage', 'disciple_tools' ); ?></h6>
                        <button class="icon-btn" onclick="close_edit(<?php echo esc_html( $journey_id > 0 ) ?>)" style="transform: scale(1.2);">
                            <dt-icon icon="mdi:close"></dt-icon>
                        </button>
                    </div>

                    <div id="edit-stage-content" class="margin-top-1">
                        <form id="stage-form" class="stage-edit-form" onsubmit="save_stage(event)">
                            <div class="fields-container">
                            <?php
                            // Still need to empty the fields for Add Stage
                            foreach ( $stage_fields as $field_key => $field ) {
                                if ( empty( $field['tile'] ) || $field_key === 'journey' ) {
                                    continue;
                                }
                                $is_required = ! empty( $field['required'] ) ? true : false;
                                $display_settings = $stage_fields;
                                $display_settings[ $field_key ]['required'] = $is_required;

                                if ( $display_settings[$field_key]['type'] === 'multi_select' ) {
                                    $display_settings[$field_key]['display'] = 'typeahead';
                                }

                                render_field_for_display( $field_key, $display_settings, [ 'post_type' => 'journey_stages' ], true, true, 'stage_', [] );
                            }
                            ?>
                            </div>
                            <div id="stage-save-container" class="button-container">
                                <button type="button" class="button button-back" onclick="close_edit()">
                                    <?php esc_html_e( 'Cancel', 'disciple_tools' ); ?>
                                </button>
                                <button type="submit" class="button">
                                    <?php esc_html_e( 'Save Stage', 'disciple_tools' ); ?>
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </section>
        </div>
    </div>
</div>

<style>
    .journey-content {
        padding-inline: 1rem;
    }

    .fields-container {
        display: grid;
        grid-template-columns: repeat(2, 1fr);
        gap: 1rem 1.5rem;
        margin-block-end: 1rem;
    }

    .slider-viewport {
        overflow-x: hidden;
        width: 100%;
        position: relative;
    }

    #slider-track {
        flex-wrap: nowrap !important;
        transition: transform 0.4s cubic-bezier(0.25, 1, 0.5, 1);
    }

    #slider-track > .cell {
        flex-shrink: 0 !important;
    }

    .shift-left {
        transform: translateX(-58.33333%);
    }

    .title-header {
        font-weight: bold;
        margin: 0;
    }

    .title-row {
        display: flex;
        justify-content: space-between;
        column-gap: 1em;
        width: 100%;
    }
    
    .title {
        padding-block-start: 1rem;
        padding-block-end: .5rem;
    }

    .help-text {
        margin-top: 0;
    }

    .button {
        padding: 0.4em 0.75em;
        border-radius: 5px;
        border: 1px solid transparent;
        background-color: var(--primary-color);
        color: #fefefe;
        margin: 0;
    }
    .button-container {
        display: flex;
        align-items: center;
        justify-content: flex-end;
        gap: .5rem;
    }

    .split-button-wrapper {
        position: relative;
        display: inline-flex;
        border-radius: 5px;
        box-shadow: 0 1px 2px rgba(0,0,0,0.05);
    }

    .split-main-btn {
        border-top-right-radius: 0;
        border-bottom-right-radius: 0;
        border-right: 1px solid rgba(255, 255, 255, 0.2);
    }

    .split-toggle-btn {
        border-top-left-radius: 0;
        border-bottom-left-radius: 0;
        padding-inline: 0.4em;
        display: inline-flex;
        align-items: center;
        justify-content: center;
    }

    .split-dropdown-menu {
        display: none;
        position: absolute;
        right: 0;
        background-color: #ffffff;
        min-width: 170px;
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
        border: 1px solid #cccccc;
        border-radius: 5px;
        z-index: 100;
        overflow: hidden;
    }
    .split-dropdown-menu.top {
        top: 100%;
        margin-top: 4px;
    }
    .split-dropdown-menu.bottom {
        bottom: 100%;
        margin-bottom: 4px;
    }
    .split-dropdown-menu.show {
        display: block;
    }

    .dropdown-item {
        display: block;
        width: 100%;
        text-align: left;
        padding: 0.5em 0.85em;
        background: transparent;
        border: none;
        color: #333333;
        cursor: pointer;
        font-size: 0.9em;
    }

    .dropdown-item:hover {
        background-color: #f0f4f8;
        color: var(--primary-color);
    }

    .button-delete {
        background-color: #ffffff;
        color: #ff0000;
        border-color: #cccccc;
    }
    .button-delete:hover {
        background-color: #f0f0f0;
        color: #ff0000;
    }
    .button-delete:focus {
        background-color: #f0f0f0;
        color: #ff0000;
    }

    .button-back {
        color: white;
    }

    .link-button {
        background: none;
        border: none;
        margin: 0;
        cursor: pointer;
        display: inline-flex;
        align-items: center;
    }

    .link-button dt-icon {
        display: inline-flex;
        align-items: center;
        font-size: 1.25em;
    }
    .link-button.inline {
        color: #0000ee;
        text-decoration: underline;
    }

    .journey-header {
        font-weight: bold;
    }

    .sortable-placeholder {
        border: 1px dashed #a0c4d9;
        background-color: #f7fbfc;
        margin: 1em 0;
        padding: 1em;
        border-radius: 5px;
    }

    .stage-name {
        font-weight: bold;
        font-size: medium;
    }

    .stage-list-header {
        display: flex;
        align-items: center;
    }

    .stage-description {
        font-style: italic;
    }

    .stage-menu {
        margin-left: auto;
        font-size: 1.5em;
    }

    .item-details {
        width: 100%;
        display: flex;
        align-items: center;
        gap: 0.5em;
    }

    .drag-handle {
        color: #999;
        cursor: grab;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        background-color: transparent;
        border: none;
        font-size: 1.75em;
        padding: 0;
    }

    .stage-actions {
        display: flex;
        align-items: center;
    }

    .icon-btn {
        background-color: transparent;
        border-width: medium;
        border-style: none;
        border-color: currentcolor;
        border-image: none;
        cursor: pointer;
        height: 0.9em;
        padding: 0px;
        color: var(--primary-color);
        transform: scale(1.5);
        padding-inline-start: .5em;
        padding-inline-end: .5em;
    }

    @keyframes fadeOut {
        0% {
        opacity: 1;
        }
        75% {
        opacity: 1;
        }
        100% {
        opacity: 0;
        }
    }

    .icon-overlay.fade-out {
        opacity: 0;
        animation: fadeOut 4s;
    }

    .icon-overlay {
        display: inline-flex;
        align-items: center;
        margin-left: 0.75rem;
        margin-bottom: 0.5rem;
        pointer-events: none;
    }

    .icon-overlay.success {
        color: var(--success-color);
        width: 1.4rem;
    }

    .journey-title {
        display: none;
        margin-block: 0;
    }

    .journey-subscript {
        display: none;
        margin-bottom: .5em;
        color: #4a4a4a;
    }

    .mobile-button-container {
        display: none;
    }

    .more-actions-wrapper {
        display: none;
        position: relative;
    }

    .more-actions-menu {
        display: none;
        position: absolute;
        top: calc(100% + 6px);
        right: 0;
        min-width: 13.5rem;
        background-color: #ffffff;
        border-radius: 12px;
        border: 1px solid #eceef2;
        box-shadow: 0 8px 24px rgba(0, 0, 0, 0.12);
        padding: 0.25rem 0;
        z-index: 200;
    }

    .more-actions-menu.open {
        display: block;
    }

    .more-action-item {
        width: 100%;
        background: transparent;
        border: none;
        border-radius: 0;
        padding: 0.85rem 1rem;
        margin: 0;
        display: flex;
        align-items: center;
        gap: 0.75rem;
        font-size: 0.95rem;
        font-weight: 500;
        color: #222222;
        text-align: left;
        cursor: pointer;
    }

    .more-action-item + .more-action-item {
        border-top: 1px solid #f0f1f4;
    }

    .more-action-item:hover {
        background-color: #f8f9fa;
    }

    .more-action-item dt-icon {
        font-size: 1.2rem;
        color: #666666;
        flex-shrink: 0;
    }

    .more-action-item.danger {
        color: #d93829;
    }

    .more-action-item.danger dt-icon {
        color: #d93829;
    }

    .mobile-hide {
        display: block;
    }

    .stage-container {
        background-color: #fefefe;
        border: 1px solid #e6e6e6;
        border-radius: 10px;
        box-shadow: 0 2px 4px #00000040;
        padding: 1rem;
    }

    .mobile-stage-header {
        display: none;
        align-items: center;
    }

    .stage-title-row {
        display: flex;
        justify-content: space-between;
        column-gap: 1em;
        width: 100%;
    }

    .mobile-only {
        display: none;
    }

    #stage-list li {
        border: 1px solid #ccc;
        border-radius: 10px;
        padding: 1em;
        margin: 1em 0;
        display: flex;
        background: #fff;
    }

    /* 39.9375em or 63.9375em for mobile views */
    @media screen and (max-width: 39.9375em) {
        .mobile-hide {
            display: none !important;
        }

        .more-actions-wrapper {
            display: block;
        }

        .bold-title {
            color: var(--primary-color);
            font-weight: bold;
        }

        .journey-subscript {
            display: block;
        }

        .journey-title {
            display: block;
            font-weight: bold;
        }

        .stage-count-icon {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 1.35rem;
            height: 1.35rem;
            padding: 0 0.35rem;
            border-radius: 999px;
            background-color: var(--primary-color);
            color: #ffffff;
            font-size: 0.75rem;
            font-weight: 700;
            line-height: 1;
        }
        .stage-count-icon.stage-number {
            background-color: var(--primary-color-light-0);
            color: var(--primary-color);
            min-width: 2rem;
            height: 2rem;
            font-size: 1rem;
            margin-inline-end: .5rem;
        }

        .mobile-button-container {
            display: flex;
            background-color: #e6e8eb;
            padding: .25em;
            border-radius: 10px;
            margin-block: 0.75rem;
        }

        .mobile-button {
            flex: 1;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.45rem;
            border-radius: 8px;
            padding: 0.5rem 0.75rem;
            font-weight: bold;
            color: #4a4a4a;
        }

        .mobile-button.active {
            background-color: #ffffff;
            color: var(--primary-color);
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.12);
        }

        .mobile-add-button {
            display: flex;
            width: 100%;
            align-items: center;
            justify-content: center;
            gap: .5rem;
            height: 4rem;
            font-weight: 700;
            font-size: medium;
            background-color: var(--primary-color-light-0);
            color: var(--primary-color);
            border: 1px dashed var(--primary-color);;
            border-radius: 10px;
        }
        .mobile-add-button dt-icon {
            font-size: 1.1em;
        }

        .stage-container {
            padding: 0 0 1rem 0;
            background-color: transparent;
            border: none;
            border-radius: 0;
            box-shadow: none;
        }

        .stage-help-text {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 0.25rem;
            margin: 0;
            color: #4a4a4a;
        }

        .stage-help-text dt-icon {
            display: inline-flex;
            align-items: center;
            vertical-align: middle;
            font-size: 1.1em;
        }

        .mobile-stage-header {
            display: flex;
            align-items: center;
        }

        .stage-title-row {
            display: none;
        }

        .mobile-only {
            display: flex;
        }

        .stage-description {
            color: #4a4a4a;
            font-style: normal;
        }

        .stage-fields {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 1rem;
            color: #4a4a4a;
            margin-top: .25rem;
        }

        .stage-fields dt-icon {
            display: inline-flex;
            align-items: center;
            vertical-align: middle;
            font-size: 1.1em;
        }

        .button-container {
            justify-content: space-between;
        }

        .fields-container {
            grid-template-columns: 1fr;
        }

        #stage-list li {
            flex-direction: column;
            align-items: flex-start;
            gap: 1em;
            justify-content: center;
            /*height: 7.5rem;*/
        }
        .stage-actions {
            display: none;
        }

        #slider-track {
            flex-wrap: wrap !important;
            transform: none !important;
            transition: none !important;
        }

        #slider-track.shift-left #section-journey-details,
        #slider-track.shift-left #section-stages-list {
            display: none;
        }

        #slider-track:not(.shift-left) #section-journey-details,
        #slider-track:not(.shift-left) #section-stages-list {
            display: none;
        }

        #slider-track.mobile-view--details:not(.shift-left) #section-journey-details {
            display: block;
        }

        #slider-track.mobile-view--stages:not(.shift-left) #section-stages-list {
            display: block;
        }

        #section-edit-stage {
            display: none;
        }

        #slider-track.shift-left #section-edit-stage {
            display: block;
        }

        ul {
            margin: 0;
        }

        .sheet-content {
            display: flex;
            flex-direction: column;
            min-width: calc(100vw - 2rem);
            padding-block: 0.5rem;
            max-height: 75dvh;
            box-sizing: border-box;
            overflow: hidden;
          }
          .filter-sheet .sheet-content {
            max-height: calc(70dvh - 5rem);
          }
          .sheet-actions { padding: 0.5rem 0; }
          .sheet-danger-zone {
            flex: 1 1 auto;
            display: flex;
            flex-direction: row;
          }

          .sheet-filter-actions {
            display: flex;
            padding: 8px 0 0;
            flex-direction: row;
          }

          .sheet-item {
            display: flex;
            align-items: center;
            gap: 14px;
            width: 100%;
            padding: 14px 20px;
            background: none;
            border: none;
            border-radius: 0;
            color: #1e293b;
            font-size: 15px;
            text-align: left;
            cursor: pointer;
          }

          .sheet-item:active,
          .sheet-item:hover {
            background-color: #f1f5f9;
          }

          .sheet-item dt-icon {
            font-size: 20px;
            color: #475569;
          }

          .sheet-delete,
          .sheet-delete dt-icon {
            color: #d93025;
          }
    }

    .dialog-content {
        padding: 1.5rem;
        color: #555555;
    }

</style>

<template id="stage-row-template">
    <li data-id="">
        <div class="item-details">
            <dt-icon class="drag-handle" icon="mdi:drag-vertical"></dt-icon>
            <span class="stage-count-icon stage-number mobile-only"></span>
            <div class="stage-data">
                <div class="stage-name"></div>
                <div class="stage-description"></div>
                <div id="stage-fields">
                    <div class="mobile-hide" id="desktop-fields"></div>
                    <div class="stage-fields mobile-only">
                        <div>
                            <dt-icon icon="mdi:link"></dt-icon>
                            <span id="mobile-links"></span>
                        </div>
                        <div>
                            <dt-icon icon="mdi:paperclip"></dt-icon>
                            <span id="mobile-attachments"></span>
                        </div>
                        <div>
                            <dt-icon icon="mdi:format-list-bulleted"></dt-icon>
                            <span id="mobile-related"></span>
                        </div>
                    </div>
                </div>
            </div>
            <button class="stage-menu mobile-only" id="stage-actions-btn" type="button">
                <dt-icon icon="mdi:dots-vertical"></dt-icon>
            </button>
        </div>
        <div class="stage-actions">
            <button class="icon-btn edit-btn"><dt-icon icon="mdi:edit"></dt-icon></button>
            <button class="icon-btn delete-btn"><dt-icon icon="mdi:delete"></dt-icon></button>
        </div>
    </li>
</template>

<dt-modal title="<?php esc_html_e( 'Confirm Delete', 'disciple_tools' ); ?>" id="dt-confirm-dialog" class="dt-delete-dialog" hideButton="true" closebutton submitbutton>
    <div slot="content" class="dialog-content">
        <?php esc_html_e( 'Are you sure you want to perform this action?', 'disciple_tools' ); ?>
    </div>
    <button slot="submit-button" type="button" class="button button-delete" id="dialog-confirm-btn">
        <?php esc_html_e( 'Delete', 'disciple_tools' ); ?>
    </button>
</dt-modal>

<dt-modal
    id="actions-sheet"
    class="actions-sheet"
    bottom
    hidebutton
>
    <div slot="content" class="sheet-content">
        <button
            class="sheet-item"
            id="sheet-edit-btn"
        >
            <dt-icon icon="mdi:edit"></dt-icon>
            <span><?php esc_html_e( 'Edit', 'disciple_tools' ); ?></span>
        </button>

        <button
            class="sheet-item"
            id="sheet-up-btn"
        >
            <dt-icon icon="mdi:arrow-up"></dt-icon>
            <span><?php esc_html_e( 'Move up', 'disciple_tools' ); ?></span>
        </button>

        <button
            class="sheet-item"
            id="sheet-down-btn"
        >
            <dt-icon icon="mdi:arrow-down"></dt-icon>
            <span><?php esc_html_e( 'Move down', 'disciple_tools' ); ?></span>
        </button>
    </div>

    <div slot="footer-content" class="sheet-danger-zone">
        <button
            class="sheet-item sheet-delete"
            id="sheet-delete-btn"
        >
            <dt-icon icon="mdi:delete"></dt-icon>
            <span><?php esc_html_e( 'Delete', 'disciple_tools' ); ?></span>
        </button>
    </div>
</dt-modal>

<?php
// Load the Disciple.Tools footer
get_footer();


?>
