<?php
/**
 * "Entries Dashboard" on the plugin's Dashboard tab: Form dropdown, stat cards,
 * "Entries Over Time" (always the last 30 days) and "Entries by Status".
 *
 * Data source:
 *  - WPForms Pro  : `{prefix}wpforms_entries` (`date` is stored in UTC).
 *  - WPForms Lite : this plugin's `{prefix}gscwpforms_submissions` (`submitted_at` is in the site timezone).
 *
 * @since 4.2.6
 */

// Exit if accessed directly.
if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('GSCWPFF_Entries_Chart')) {

    class GSCWPFF_Entries_Chart
    {
        /** Number of days in the "Entries Over Time" chart, today included. */
        const DAYS = 30;

        /** Nonce action of the Form dropdown request. */
        const NONCE = 'gscwpff-dashboard-stats';

        /**
         * Table and column names of the entry source, resolved once per request.
         *
         * @var array|null
         */
        private $source = null;

        /**
         * AJAX: the numbers for the form picked in the dropdown.
         */
        public static function ajax_stats()
        {
            check_ajax_referer(self::NONCE, 'security');

            if (!current_user_can('manage_options')) {
                wp_send_json_error(array('message' => __('You do not have permission to perform this action.', 'gsheetconnector-wpforms')), 403);
            }

            $form_id = isset($_POST['form_id']) ? absint(wp_unslash($_POST['form_id'])) : 0;

            $dashboard = new self();
            wp_send_json_success($dashboard->get_data($form_id));
        }

        /**
         * Stat card counts (all time) and entries per day for the last 30 days
         * (oldest first, days without entries are 0).
         *
         * @param int $form_id WPForms form ID. 0 = every form.
         * @return array{total:int,unread:int,read:int,new_today:int,labels:string[],values:int[]}
         */
        public function get_data($form_id = 0)
        {
            $today  = new DateTimeImmutable('today', wp_timezone());
            $start  = $today->modify('-' . (self::DAYS - 1) . ' days');
            $status = $this->query_status_counts($form_id);
            $counts = $this->query_daily_counts($form_id, $start, $today->modify('+1 day'));

            $labels = array();
            $values = array();
            for ($day = $start; $day <= $today; $day = $day->modify('+1 day')) {
                $key      = $day->format('Y-m-d');
                $labels[] = wp_date('M j', $day->getTimestamp());
                $values[] = isset($counts[$key]) ? $counts[$key] : 0;
            }

            return array(
                'total'     => $status['total'],
                'unread'    => $status['total'] - $status['read'],
                'read'      => $status['read'],
                'new_today' => $values[self::DAYS - 1],
                'labels'    => $labels,
                'values'    => $values,
            );
        }

        /**
         * Print the section. assets/js/gscwpff-entries-chart.js draws the charts from "data-stats".
         */
        public function render()
        {
            $data  = $this->get_data(0);
            $forms = $this->get_forms();
            $links = $this->entry_links(0);

            $data['i18n'] = array(
                'entries' => __('Entries', 'gsheetconnector-wpforms'),
                'read'    => __('Read', 'gsheetconnector-wpforms'),
                'unread'  => __('Unread', 'gsheetconnector-wpforms'),
                'total'   => __('Total', 'gsheetconnector-wpforms'),
            );
            ?>
            <div id="gscwpff-entries-dashboard" class="gscwpff-entries-dashboard mt-30 welcome-wrapper"
                data-nonce="<?php echo esc_attr(wp_create_nonce(self::NONCE)); ?>"
                data-stats="<?php echo esc_attr(wp_json_encode($data)); ?>">

                <div class="welcome-heading mb-15">
                    <span><?php echo esc_html__('Entries Dashboard', 'gsheetconnector-wpforms'); ?></span>
                </div>
                <p><?php echo esc_html__('Track how your WPForms submissions are coming in and which ones still need attention.', 'gsheetconnector-wpforms'); ?></p>

                <div class="gscwpff-filter-form mb-20">
                    <label for="gscwpff-form-filter"><?php echo esc_html__('Form', 'gsheetconnector-wpforms'); ?></label>
                    <select id="gscwpff-form-filter" autocomplete="off">
                        <option value="0" data-total-url="<?php echo esc_url($links['total']); ?>" data-unread-url="<?php echo esc_url($links['unread']); ?>">
                            <?php
                            /* translators: %s: total entry count across every form. */
                            echo esc_html(sprintf(__('All Forms (%s)', 'gsheetconnector-wpforms'), number_format_i18n($data['total'])));
                            ?>
                        </option>
                        <?php foreach ($forms as $form) : ?>
                            <?php $form_links = $this->entry_links($form['id']); ?>
                            <option value="<?php echo esc_attr($form['id']); ?>" data-total-url="<?php echo esc_url($form_links['total']); ?>" data-unread-url="<?php echo esc_url($form_links['unread']); ?>">
                                <?php echo esc_html(sprintf('%1$s (%2$s)', $form['title'], number_format_i18n($form['count']))); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <span id="gscwpff-loader" class="gscwpff-loader d-none" aria-hidden="true"></span>
                </div>

                <div class="gscwpff-stat-grid mb-30">
                    <a id="gscwpff-link-total" class="gscwpff-stat-card" href="<?php echo esc_url($links['total']); ?>" target="_blank" rel="noopener">
                        <?php $this->render_stat('total', 'dashicons-list-view', __('Total Entries', 'gsheetconnector-wpforms'), $data['total']); ?>
                    </a>
                    <a id="gscwpff-link-unread" class="gscwpff-stat-card" href="<?php echo esc_url($links['unread']); ?>" target="_blank" rel="noopener">
                        <?php $this->render_stat('unread', 'dashicons-email-alt', __('Unread', 'gsheetconnector-wpforms'), $data['unread']); ?>
                    </a>
                    <div class="gscwpff-stat-card">
                        <?php $this->render_stat('read', 'dashicons-yes', __('Read', 'gsheetconnector-wpforms'), $data['read']); ?>
                    </div>
                    <div class="gscwpff-stat-card">
                        <?php $this->render_stat('new_today', 'dashicons-plus-alt2', __('New Today', 'gsheetconnector-wpforms'), $data['new_today']); ?>
                    </div>
                </div>

                <div class="gscwpff-chart-grid mb-30">
                    <div class="gscwpff-chart-card">
                        <div class="para-heading fw-600 mb-20"><?php echo esc_html__('Entries Over Time (Last 30 Days)', 'gsheetconnector-wpforms'); ?></div>
                        <div class="gscwpff-chart-canvas gscwpff-chart-canvas-line">
                            <canvas id="gscwpff-entries-chart" role="img" aria-label="<?php echo esc_attr__('Entries per day for the last 30 days', 'gsheetconnector-wpforms'); ?>"></canvas>
                        </div>
                    </div>
                    <div class="gscwpff-chart-card">
                        <div class="para-heading fw-600 mb-20"><?php echo esc_html__('Entries by Status', 'gsheetconnector-wpforms'); ?></div>
                        <div class="gscwpff-chart-canvas gscwpff-chart-canvas-pie">
                            <canvas id="gscwpff-status-chart" role="img" aria-label="<?php echo esc_attr__('Read and unread entries', 'gsheetconnector-wpforms'); ?>"></canvas>
                        </div>
                    </div>
                </div>

                <div class="text-right">
                    <a class="button gscwpff-view-all-entries" href="<?php echo esc_url($links['total']); ?>" target="_blank" rel="noopener">
                        <?php echo esc_html__('View All Entries', 'gsheetconnector-wpforms'); ?>
                    </a>
                </div>
            </div>
            <?php
        }

        /**
         * Inside of one stat card.
         *
         * @param string $key   Key in get_data(), also used in the element ID and icon class.
         * @param string $icon  Dashicon class.
         * @param string $label Translated label.
         * @param int    $count Number shown.
         */
        private function render_stat($key, $icon, $label, $count)
        {
            ?>
            <div class="gscwpff-stat-icon gscwpff-stat-icon-<?php echo esc_attr($key); ?>">
                <span class="dashicons <?php echo esc_attr($icon); ?>"></span>
            </div>
            <div>
                <div class="gscwpff-stat-label"><?php echo esc_html($label); ?></div>
                <div class="gscwpff-stat-number" id="gscwpff-stat-<?php echo esc_attr($key); ?>"><?php echo esc_html(number_format_i18n($count)); ?></div>
            </div>
            <?php
        }

        /**
         * Where the Total / Unread cards lead.
         *
         * @param int $form_id WPForms form ID. 0 = every form.
         * @return array{total:string,unread:string}
         */
        private function entry_links($form_id)
        {
            if (gscwpff_wpforms_is_free()) {
                if (!$form_id) {
                    $url = admin_url('admin.php?page=wpforms-entries');
                    return array('total' => $url, 'unread' => $url);
                }

                $url = admin_url('admin.php?page=wpforms-entries&view=list&form_id=' . (int) $form_id);
                return array('total' => $url, 'unread' => $url . '&type=unread');
            }

            // WPForms Lite has no entries screen: use this plugin's WPForms Database tab.
            $url = admin_url('admin.php?page=wpform-google-sheet-config&tab=wpform-database');
            if ($form_id) {
                $url .= '&formId=' . (int) $form_id;
            }

            return array('total' => $url, 'unread' => $url);
        }

        /**
         * Published forms with their entry counts, for the dropdown.
         *
         * @return array<int,array{id:int,title:string,count:int}>
         */
        private function get_forms()
        {
            global $wpdb;

            $source = $this->source();
            $counts = array();

            if ($source) {
                // Table and condition come from source(), never from request input.
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
                $rows = $wpdb->get_results("SELECT form_id, COUNT(*) AS total FROM `{$source['table']}` WHERE {$source['where']} GROUP BY form_id");
                foreach ((array) $rows as $row) {
                    $counts[(int) $row->form_id] = (int) $row->total;
                }
            }

            $posts = get_posts(array(
                'post_type'      => 'wpforms',
                'post_status'    => 'publish',
                'posts_per_page' => -1,
                'orderby'        => 'title',
                'order'          => 'ASC',
                'no_found_rows'  => true,
            ));

            $forms = array();
            foreach ($posts as $post) {
                $forms[] = array(
                    'id'    => (int) $post->ID,
                    'title' => '' !== $post->post_title ? $post->post_title : __('(no title)', 'gsheetconnector-wpforms'),
                    'count' => isset($counts[$post->ID]) ? $counts[$post->ID] : 0,
                );
            }

            return $forms;
        }

        /**
         * All-time total and read entry counts.
         *
         * @param int $form_id WPForms form ID. 0 = every form.
         * @return array{total:int,read:int}
         */
        private function query_status_counts($form_id)
        {
            global $wpdb;

            $source = $this->source();
            if (!$source) {
                return array('total' => 0, 'read' => 0);
            }

            // Table, column and condition come from source(), never from request input; every value is bound via prepare().
            // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
            $row = $wpdb->get_row(
                $wpdb->prepare(
                    "SELECT COUNT(*) AS total, SUM(`{$source['read']}` = 1) AS num_read
                    FROM `{$source['table']}`
                    WHERE (%d = 0 OR form_id = %d) AND {$source['where']}",
                    $form_id,
                    $form_id
                )
            );
            // phpcs:enable

            return array(
                'total' => $row ? (int) $row->total : 0,
                'read'  => $row ? (int) $row->num_read : 0,
            );
        }

        /**
         * Entry counts per local day within [$from, $until).
         *
         * @param int               $form_id WPForms form ID. 0 = every form.
         * @param DateTimeImmutable $from    First moment included (site timezone).
         * @param DateTimeImmutable $until   First moment excluded (site timezone).
         * @return array<string,int> 'Y-m-d' => count.
         */
        private function query_daily_counts($form_id, $from, $until)
        {
            global $wpdb;

            $source = $this->source();
            if (!$source) {
                return array();
            }

            $offset = 0;
            if ($source['is_utc']) {
                // Shift UTC to the site timezone; a numeric offset needs no MySQL timezone tables.
                $offset = wp_timezone()->getOffset(new DateTime('now'));
                $utc    = new DateTimeZone('UTC');
                $from   = $from->setTimezone($utc);
                $until  = $until->setTimezone($utc);
            }

            // Table, column and condition come from source(), never from request input; every value is bound via prepare().
            // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
            $rows = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT DATE(DATE_ADD(`{$source['date']}`, INTERVAL %d SECOND)) AS entry_day, COUNT(*) AS total
                    FROM `{$source['table']}`
                    WHERE `{$source['date']}` >= %s AND `{$source['date']}` < %s
                        AND (%d = 0 OR form_id = %d) AND {$source['where']}
                    GROUP BY entry_day",
                    $offset,
                    $from->format('Y-m-d H:i:s'),
                    $until->format('Y-m-d H:i:s'),
                    $form_id,
                    $form_id
                )
            );
            // phpcs:enable

            $counts = array();
            foreach ((array) $rows as $row) {
                $counts[$row->entry_day] = (int) $row->total;
            }

            return $counts;
        }

        /**
         * Which table the entries live in.
         *
         * @return array{table:string,date:string,read:string,where:string,is_utc:bool}|array Empty when no table exists.
         */
        private function source()
        {
            if (null !== $this->source) {
                return $this->source;
            }

            global $wpdb;

            $pro_table = $wpdb->prefix . 'wpforms_entries';
            $own_table = $wpdb->prefix . 'gscwpforms_submissions';

            if (gscwpff_wpforms_is_free() && $this->table_exists($pro_table)) {
                $this->source = array(
                    'table'  => $pro_table,
                    'date'   => 'date',
                    'read'   => 'viewed',
                    // Spam and trashed entries are left out, as in WPForms' own entry list.
                    'where'  => "status NOT IN ('spam', 'trash')",
                    'is_utc' => true,
                );
            } elseif ($this->table_exists($own_table)) {
                $this->source = array(
                    'table'  => $own_table,
                    'date'   => 'submitted_at',
                    'read'   => 'is_read',
                    'where'  => '1=1',
                    'is_utc' => false,
                );
            } else {
                $this->source = array();
            }

            return $this->source;
        }

        /**
         * @param string $table Full table name.
         * @return bool
         */
        private function table_exists($table)
        {
            global $wpdb;

            // esc_like(): "_" is a LIKE wildcard.
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            return $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) === $table;
        }
    }
}
