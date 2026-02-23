<?php
/*
Plugin Name: WooCommerce Shipping Time
Description: Adds shipping time countdown functionality to WooCommerce
Version: 2.0
Author: goweb.pl
Author URI: https://goweb.pl
*/

// Add menu item in admin
add_action('admin_menu', 'wst_add_admin_menu');
function wst_add_admin_menu() {
    add_menu_page(
        'Czas wysyłki',
        'Czas wysyłki',
        'manage_options',
        'wst_shipping_time',
        'wst_settings_page',
        'dashicons-clock',
        80
    );
}

// Settings page
function wst_settings_page() {
    // Domyślne święta ustawowe w Polsce (powtarzalne co roku, format MM-DD)
    $default_blocked_days = [
        '01-01', // Nowy Rok
        '01-06', // Trzech Króli
        '04-05', // Wielkanoc (data przykładowa)
        '04-06', // Poniedziałek Wielkanocny (data przykładowa)
        '05-01', // Święto Państwowe
        '05-03', // Święto Konstytucji 3 Maja
        '05-24', // Zielone Świątki (data przykładowa)
        '06-04', // Boże Ciało (data przykładowa)
        '08-15', // Wniebowzięcie NMP
        '11-01', // Wszystkich Świętych
        '11-11', // Święto Niepodległości
        '12-24', // Wigilia
        '12-25', // Boże Narodzenie (1 dzień)
        '12-26', // Boże Narodzenie (2 dzień)
    ];

    // Save settings
    if (isset($_POST['wst_save_settings'])) {
        // Legacy global cutoff (fallback)
        update_option('wst_cutoff_hour', sanitize_text_field($_POST['wst_cutoff_hour'] ?? ''));

        // Per-day cutoff hours
        $per_day_cutoffs = [];
        if (!empty($_POST['wst_cutoff_hours']) && is_array($_POST['wst_cutoff_hours'])) {
            foreach ($_POST['wst_cutoff_hours'] as $day_key => $time) {
                $per_day_cutoffs[$day_key] = sanitize_text_field($time);
            }
        }
        update_option('wst_cutoff_hours', $per_day_cutoffs);

        // Active shipping days
        update_option('wst_active_days', array_map('sanitize_text_field', $_POST['wst_active_days'] ?? []));

        // Custom message
        update_option('wst_custom_message_enabled', isset($_POST['wst_custom_message_enabled']) ? '1' : '0');
        update_option('wst_custom_message', wp_kses_post($_POST['wst_custom_message']));

        // Accent color
        $accent_color = isset($_POST['wst_accent_color']) ? sanitize_hex_color($_POST['wst_accent_color']) : '';
        if (empty($accent_color)) {
            $accent_color = '#c71630';
        }
        update_option('wst_accent_color', $accent_color);

        // Text color
        $text_color = isset($_POST['wst_text_color']) ? sanitize_hex_color($_POST['wst_text_color']) : '';
        if (empty($text_color)) {
            $text_color = '#111827';
        }
        update_option('wst_text_color', $text_color);

        // Background color
        $background_color = isset($_POST['wst_background_color']) ? sanitize_hex_color($_POST['wst_background_color']) : '';
        if (empty($background_color)) {
            $background_color = '#ffffff';
        }
        update_option('wst_background_color', $background_color);

        // Border color
        $border_color = isset($_POST['wst_border_color']) ? sanitize_hex_color($_POST['wst_border_color']) : '';
        if (empty($border_color)) {
            $border_color = '#e2e2e2';
        }
        update_option('wst_border_color', $border_color);

        // Blocked dates (no shipping)
        $blocked_dates_raw = isset($_POST['wst_blocked_dates']) ? wp_unslash($_POST['wst_blocked_dates']) : '';
        $blocked_dates      = [];
        if (!empty($blocked_dates_raw)) {
            $lines = preg_split('/[\r\n]+/', $blocked_dates_raw);
            foreach ($lines as $line) {
                $line = trim($line);
                if ($line === '') {
                    continue;
                }
                // Obsługujemy zarówno stare wpisy RRRR-MM-DD (konwertujemy na MM-DD), jak i nowe MM-DD
                if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $line)) {
                    $line = substr($line, 5); // MM-DD
                }
                if (preg_match('/^\d{2}-\d{2}$/', $line)) {
                    $blocked_dates[] = $line;
                }
            }
        }
        update_option('wst_blocked_dates', $blocked_dates);

        echo '<div class="updated"><p>Ustawienia zapisane!</p></div>';
        // Po zapisie wymuś jedno automatyczne przeładowanie strony,
        // żeby podgląd na pewno korzystał z nowych styli i opcji.
        echo '<script>window.addEventListener("load",function(){if(!window.wstReloaded){window.wstReloaded=1;location.replace(location.href);}});</script>';
    }

    // Po zapisie ustawień preferujemy świeżo przesłane wartości (z POST),
    // w przeciwnym razie bierzemy je z opcji.
    $cutoff_hour            = get_option('wst_cutoff_hour', '14:00');
    $per_day_cutoffs        = get_option('wst_cutoff_hours', []);
    $active_days            = get_option('wst_active_days', ['mon', 'tue', 'wed', 'thu', 'fri']);
    $custom_message_enabled = get_option('wst_custom_message_enabled', '0');
    $custom_message         = get_option('wst_custom_message', '');

    if (!isset($accent_color)) {
        $accent_color = get_option('wst_accent_color', '#c71630');
    }
    if (!isset($text_color)) {
        $text_color = get_option('wst_text_color', '#111827');
    }
    if (!isset($background_color)) {
        $background_color = get_option('wst_background_color', '#ffffff');
    }
    if (!isset($border_color)) {
        $border_color = get_option('wst_border_color', '#e2e2e2');
    }

    $blocked_dates_saved    = get_option('wst_blocked_dates', []);

    // Jeśli nie ma jeszcze zapisanych dat, ustaw domyślne święta (powtarzalne co roku)
    if (empty($blocked_dates_saved)) {
        $blocked_dates_saved = $default_blocked_days;
    }

    $blocked_dates_textarea = implode("\n", $blocked_dates_saved);

    // Upewnij się, że aktualne kolory są zastosowane w podglądzie (po ewentualnym zapisie)
    if (wp_style_is('wst-styles', 'enqueued')) {
        $inline_css = wst_build_color_css();
        if ($inline_css) {
            wp_add_inline_style('wst-styles', $inline_css);
        }
    }

    $days = [
        'mon' => 'Poniedziałek',
        'tue' => 'Wtorek',
        'wed' => 'Środa',
        'thu' => 'Czwartek',
        'fri' => 'Piątek',
        'sat' => 'Sobota',
        'sun' => 'Niedziela'
    ];
    ?>
    <div class="wrap wst-admin-wrap">
        <h1 class="wst-admin-title">Czas wysyłki</h1>

        <div class="wst-admin-header">
            <div class="wst-admin-header-left">
                <div class="wst-admin-plugin-name">WooCommerce Shipping Time</div>
                <div class="wst-admin-plugin-desc">Wyświetlanie czasu dostawy w sklepie</div>
            </div>
            <div class="wst-admin-header-right">
                <img src="https://goweb.pl/wp-content/uploads/elementor/thumbs/goweb_dark_rgb-rboryoes2jovsx95lhobp2y83bffqjtk2rhqhqd8ae.png" alt="goweb.pl" />
            </div>
        </div>

        <form method="post">
        <div class="wst-admin-grid">
            <div class="wst-admin-card">
                <h2>Podgląd komunikatu</h2>
                <p class="description">Podgląd komunikatu dla wybranej daty i godziny.</p>
                <div class="wst-preview-controls">
                    <div class="wst-preview-row">
                        <label>
                            <span>Przykładowa data:</span>
                            <input type="date" id="wst_preview_date">
                        </label>
                        <label>
                            <span>Przykładowa godzina:</span>
                            <input type="time" id="wst_preview_time" step="60">
                        </label>
                        <button type="button" class="button" id="wst_preview_refresh">Odśwież podgląd</button>
                    </div>
                </div>
                <div class="wst-preview-box">
                    <div id="wst_preview_output">
                        <div class="woocommerce-cart">
                            <div class="wst-shipping-time" style="<?php
                                echo 'border-left-color:' . esc_attr($accent_color) . ';';
                                echo 'border-top-color:' . esc_attr($border_color) . ';';
                                echo 'border-right-color:' . esc_attr($border_color) . ';';
                                echo 'border-bottom-color:' . esc_attr($border_color) . ';';
                                echo 'background-color:' . esc_attr($background_color) . ';';
                                echo 'color:' . esc_attr($text_color) . ';';
                            ?>">
                                <?php
                                $preview_message = wst_get_shipping_message();
                                $custom_enabled  = get_option('wst_custom_message_enabled', '0');
                                $icon            = '<span class="wst-time-icon" aria-hidden="true"></span>';

                                if ($custom_enabled !== '1') {
                                    if (strpos($preview_message, 'Zamów w ciągu') === 0) {
                                        $preview_message = 'Zamów ten produkt' . substr($preview_message, strlen('Zamów'));
                                    }
                                }

                                // Ikona zawsze na początku, również w podglądzie
                                $preview_message = $icon . ' ' . $preview_message;

                                echo $preview_message;
                                ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="wst-admin-card">
                <h2>Harmonogram wysyłek</h2>
                <p class="description">Ustaw dni oraz godziny graniczne wysyłki osobno dla każdego dnia tygodnia.</p>

                <table class="form-table wst-admin-table">
                    <tr>
                        <th>Domyślna godzina graniczna</th>
                        <td>
                            <input type="time" name="wst_cutoff_hour" value="<?php echo esc_attr($cutoff_hour); ?>">
                            <p class="description">Wykorzystywana, gdy dla danego dnia nie podano osobnej godziny.</p>
                        </td>
                    </tr>
                    <tr>
                        <th>Dni i godziny wysyłki</th>
                        <td>
                            <div class="wst-days-grid">
                                <?php foreach ($days as $key => $label): 
                                    $day_cutoff = $per_day_cutoffs[$key] ?? '';
                                ?>
                                    <div class="wst-day-row">
                                        <label class="wst-day-label">
                                            <input type="checkbox" name="wst_active_days[]" value="<?php echo esc_attr($key); ?>" <?php checked(in_array($key, $active_days)); ?>>
                                            <span><?php echo esc_html($label); ?></span>
                                        </label>
                                        <input type="time" name="wst_cutoff_hours[<?php echo esc_attr($key); ?>]" value="<?php echo esc_attr($day_cutoff); ?>" placeholder="<?php echo esc_attr($cutoff_hour); ?>">
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            <p class="description">Zaznacz dni, w których realizowana jest wysyłka, oraz opcjonalnie podaj godzinę graniczną dla każdego dnia (w przeciwnym razie użyta będzie godzina domyślna).</p>
                        </td>
                    </tr>
                </table>
            </div>

            <div class="wst-admin-card">
                <h2>Dni bez wysyłki</h2>
                <p class="description">Wybierz daty, w których wysyłka nie jest realizowana.</p>
                <table class="form-table wst-admin-table">
                    <tr>
                        <th>Dodaj dzień bez wysyłki</th>
                        <td>
                            <div class="wst-blocked-date-controls">
                                <select id="wst_blocked_month">
                                    <option value="">Miesiąc</option>
                                    <option value="01">Styczeń</option>
                                    <option value="02">Luty</option>
                                    <option value="03">Marzec</option>
                                    <option value="04">Kwiecień</option>
                                    <option value="05">Maj</option>
                                    <option value="06">Czerwiec</option>
                                    <option value="07">Lipiec</option>
                                    <option value="08">Sierpień</option>
                                    <option value="09">Wrzesień</option>
                                    <option value="10">Październik</option>
                                    <option value="11">Listopad</option>
                                    <option value="12">Grudzień</option>
                                </select>
                                <select id="wst_blocked_day">
                                    <option value="">Dzień</option>
                                    <?php for ($d = 1; $d <= 31; $d++): ?>
                                        <option value="<?php printf('%02d', $d); ?>"><?php echo $d; ?></option>
                                    <?php endfor; ?>
                                </select>
                                <button type="button" class="button" id="wst_add_blocked_date">Dodaj dzień</button>
                            </div>
                            <div id="wst_blocked_dates_chips"></div>
                            <textarea name="wst_blocked_dates" id="wst_blocked_dates_storage" rows="8" style="width: 100%; max-width: 400px; display:none;"><?php echo esc_textarea($blocked_dates_textarea); ?></textarea>
                            <p class="description">Domyślnie uzupełnione są ustawowe święta w Polsce.</p>
                        </td>
                    </tr>
                </table>
            </div>

            <div class="wst-admin-card">
                <h2>Kolorystyka</h2>
                <table class="form-table wst-admin-table">
                    <tr>
                        <th>Kolor akcentu</th>
                        <td>
                            <input type="color" name="wst_accent_color" value="<?php echo esc_attr($accent_color); ?>">
                            <p class="description">Wybierz kolor lewego obramowania oraz czasu wysyłki.</p>
                        </td>
                    </tr>
                    <tr>
                        <th>Kolor tekstu</th>
                        <td>
                            <input type="color" name="wst_text_color" value="<?php echo esc_attr($text_color); ?>">
                            <p class="description">Wybierz kolor tekstu w komunikacie.</p>
                        </td>
                    </tr>
                    <tr>
                        <th>Tło belki</th>
                        <td>
                            <input type="color" name="wst_background_color" value="<?php echo esc_attr($background_color); ?>">
                            <p class="description">Wybierz kolor tła belki.</p>
                        </td>
                    </tr>
                    <tr>
                        <th>Kolor obramowania</th>
                        <td>
                            <input type="color" name="wst_border_color" value="<?php echo esc_attr($border_color); ?>">
                            <p class="description">Wybierz kolor obramowania belki.</p>
                        </td>
                    </tr>
                </table>
            </div>

            <div class="wst-admin-card">
                <h2>Własny komunikat</h2>
                <table class="form-table wst-admin-table">
                    <tr>
                        <th>Wyświetl komunikat własny</th>
                        <td>
                            <label class="wst-toggle">
                                <input type="checkbox" name="wst_custom_message_enabled" value="1" <?php checked($custom_message_enabled, '1'); ?> id="wst_custom_message_enabled">
                                <span class="wst-toggle-slider"></span>
                                <span class="wst-toggle-label">Włącz własny komunikat</span>
                            </label>
                            <p class="description">Po zaznaczeniu będzie wyświetlany tylko własny komunikat zamiast automatycznego.</p>
                        </td>
                    </tr>
                    <tr id="wst_custom_message_row" style="<?php echo $custom_message_enabled !== '1' ? 'display:none;' : ''; ?>">
                        <th>Treść własnego komunikatu</th>
                        <td>
                            <textarea name="wst_custom_message" rows="5" style="width: 100%; max-width: 600px;\"><?php echo esc_textarea($custom_message); ?></textarea>
                            <p class="description">Wprowadź treść komunikatu. Możesz używać HTML.</p>
                        </td>
                    </tr>
                </table>
            </div>

        </div>

        <script>
            jQuery(document).ready(function($) {
                var wstPreviewNonce = '<?php echo wp_create_nonce('wst_preview_nonce'); ?>';

                // Toggle własnego komunikatu
                $('#wst_custom_message_enabled').on('change', function() {
                    if ($(this).is(':checked')) {
                        $('#wst_custom_message_row').slideDown(150);
                    } else {
                        $('#wst_custom_message_row').slideUp(150);
                    }
                });

                // Dni bez wysyłki - obsługa kalendarza i kafelków
                var storage = $('#wst_blocked_dates_storage');
                var chipsContainer = $('#wst_blocked_dates_chips');

                // Podświetlanie zaznaczonych dni wysyłki
                function refreshDayRowsHighlight() {
                    $('.wst-day-row').each(function() {
                        var row = $(this);
                        var checkbox = row.find('input[type="checkbox"][name="wst_active_days[]"]');
                        if (checkbox.is(':checked')) {
                            row.addClass('wst-day-active');
                        } else {
                            row.removeClass('wst-day-active');
                        }
                    });
                }

                refreshDayRowsHighlight();

                $(document).on('change', 'input[type="checkbox"][name="wst_active_days[]"]', function() {
                    refreshDayRowsHighlight();
                });

                // Podgląd kolorystyki w zapleczu (akcent, tekst, tło, obramowanie) bez konieczności odświeżania
                var $accentInput  = $('input[name="wst_accent_color"]');
                var $textInput    = $('input[name="wst_text_color"]');
                var $bgInput      = $('input[name="wst_background_color"]');
                var $borderInput  = $('input[name="wst_border_color"]');

                function applyColorPreviewFromValues(accent, text, bg, border) {
                    accent = accent || '#c71630';
                    text   = text   || '#111827';
                    bg     = bg     || '#ffffff';
                    border = border || '#e2e2e2';

                    var $box = $('#wst_preview_output .wst-shipping-time');
                    var $cd  = $('#wst_preview_output .wst-countdown');

                    $box.css({
                        'border-left-color':   accent,
                        'border-top-color':    border,
                        'border-right-color':  border,
                        'border-bottom-color': border,
                        'background-color':    bg,
                        'color':               text
                    });

                    $cd.css('color', accent);
                }

                function applyColorPreviewFromInputs() {
                    applyColorPreviewFromValues(
                        $accentInput.val(),
                        $textInput.val(),
                        $bgInput.val(),
                        $borderInput.val()
                    );
                }

                if ($accentInput.length) {
                    // Pierwsze wywołanie – zawsze na podstawie aktualnych wartości w inputach
                    applyColorPreviewFromInputs();

                    // Dalej reagujemy na zmiany w polach
                    $accentInput.on('input change', applyColorPreviewFromInputs);
                    $textInput.on('input change', applyColorPreviewFromInputs);
                    $bgInput.on('input change', applyColorPreviewFromInputs);
                    $borderInput.on('input change', applyColorPreviewFromInputs);
                }

                function parseStoredDates() {
                    var value = storage.val() || '';
                    var lines = value.split(/\r?\n/);
                    var dates = [];
                    lines.forEach(function(line) {
                        line = $.trim(line);
                        if (!line) return;
                        // Przechowujemy w formacie MM-DD
                        if (/^\d{2}-\d{2}$/.test(line)) {
                            if (dates.indexOf(line) === -1) {
                                dates.push(line);
                            }
                        }
                    });
                    // posortuj rosnąco
                    dates.sort();
                    return dates;
                }

                function renderChips() {
                    var dates = parseStoredDates();
                    chipsContainer.empty();
                    dates.forEach(function(date) {
                        var chip = $('<span class="wst-chip" data-date="' + date + '"></span>');
                        // Wyświetlamy w formacie dd.mm, przechowujemy jako MM-DD
                        var parts = date.split('-');
                        var display = date;
                        if (parts.length === 2) {
                            display = parts[1] + '.' + parts[0];
                        }
                        chip.append($('<span></span>').text(display));
                        var removeBtn = $('<button type="button" aria-label="Usuń dzień">×</button>');
                        removeBtn.on('click', function() {
                            removeDate(date);
                        });
                        chip.append(removeBtn);
                        chipsContainer.append(chip);
                    });
                }

                function storeDates(dates) {
                    storage.val(dates.join("\n"));
                    renderChips();
                }

                function addDate(month, day) {
                    if (!month || !day) return;
                    var md    = month + '-' + day;
                    var dates = parseStoredDates();
                    if (dates.indexOf(md) === -1) {
                        dates.push(md);
                        dates.sort();
                        storeDates(dates);
                    }
                }

                function removeDate(date) {
                    var dates = parseStoredDates();
                    dates = dates.filter(function(d) { return d !== date; });
                    storeDates(dates);
                }

                // Inicjalne wyrenderowanie
                renderChips();

                $('#wst_add_blocked_date').on('click', function() {
                    var month = $('#wst_blocked_month').val();
                    var day   = $('#wst_blocked_day').val();
                    addDate(month, day);
                });

                // Podgląd komunikatu (AJAX, symulacja daty/godziny)
                $('#wst_preview_refresh').on('click', function() {
                    var date = $('#wst_preview_date').val();
                    var time = $('#wst_preview_time').val();

                    $.post(ajaxurl, {
                        action: 'wst_preview_message',
                        nonce: wstPreviewNonce,
                        date: date,
                        time: time
                    }, function(response) {
                        if (response && response.success && response.data && response.data.html) {
                            $('#wst_preview_output').html(response.data.html);
                        }
                    });
                });
            });
        </script>

        <?php submit_button('Zapisz ustawienia', 'primary', 'wst_save_settings'); ?>
        </form>
    </div>
    <?php
}

// Calculate time remaining
function wst_get_shipping_message($context = 'general', $simulated_timestamp = null) {
    // Check if custom message is enabled
    $custom_message_enabled = get_option('wst_custom_message_enabled', '0');
    if ($custom_message_enabled === '1') {
        $custom_message = get_option('wst_custom_message', '');
        if (!empty($custom_message)) {
            return $custom_message;
        }
    }

    // Globalny fallback jeśli nie ma ustawionych godzin per-dzień
    $cutoff_hour   = get_option('wst_cutoff_hour', '14:00');
    $per_day_times = get_option('wst_cutoff_hours', []);
    $active_days   = get_option('wst_active_days', ['mon', 'tue', 'wed', 'thu', 'fri']);

    $days_map = [
        'monday' => 'mon',
        'tuesday' => 'tue',
        'wednesday' => 'wed',
        'thursday' => 'thu',
        'friday' => 'fri',
        'saturday' => 'sat',
        'sunday' => 'sun'
    ];

    $days_display = [
        'monday' => 'w poniedziałek',
        'tuesday' => 'we wtorek',
        'wednesday' => 'w środę',
        'thursday' => 'w czwartek',
        'friday' => 'w piątek',
        'saturday' => 'w sobotę',
        'sunday' => 'w niedzielę'
    ];

    $blocked_dates = get_option('wst_blocked_dates', []);
    if (!is_array($blocked_dates)) {
        $blocked_dates = [];
    }

    // Znormalizowane dni zablokowane w formacie MM-DD (powtarzalne co roku)
    $blocked_days = [];
    foreach ($blocked_dates as $bd) {
        if (!is_string($bd)) {
            continue;
        }
        $bd = trim($bd);
        if ($bd === '') {
            continue;
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $bd)) {
            $bd = substr($bd, 5);
        }
        if (preg_match('/^\d{2}-\d{2}$/', $bd)) {
            $blocked_days[] = $bd;
        }
    }
    $blocked_days = array_values(array_unique($blocked_days));

    // Używamy symulowanego czasu, jeśli został przekazany (np. podgląd w panelu admina)
    $current_time = $simulated_timestamp ? (int) $simulated_timestamp : current_time('timestamp');
    $current_day  = strtolower(date('l', $current_time));

    // Funkcja pomocnicza: pobierz godzinę graniczną dla danego timestampa
    $get_cutoff_for_timestamp = function ($timestamp) use ($per_day_times, $cutoff_hour) {
        $day_name   = strtolower(date('l', $timestamp));
        $day_key    = substr($day_name, 0, 3); // mon, tue, wed, itd.
        $day_cutoff = $per_day_times[$day_key] ?? '';
        $time_str   = $day_cutoff !== '' ? $day_cutoff : $cutoff_hour;
        return strtotime(date('Y-m-d', $timestamp) . ' ' . $time_str);
    };

    $today_cutoff = $get_cutoff_for_timestamp($current_time);

    // Sprawdź, czy dany dzień jest zablokowany (lista dni MM-DD) lub nieaktywny
    $is_day_blocked = function ($timestamp) use ($blocked_days, $days_map, $active_days) {
        $month_day = date('m-d', $timestamp);
        if (in_array($month_day, $blocked_days, true)) {
            return true;
        }

        $day_name = strtolower(date('l', $timestamp));
        $day_key  = $days_map[$day_name] ?? null;
        if (!$day_key || !in_array($day_key, $active_days, true)) {
            return true;
        }

        return false;
    };

    // Jeśli dzisiaj jest zablokowany albo po godzinie granicznej – szukamy kolejnego dnia roboczego
        if ($current_time > $today_cutoff || $is_day_blocked($current_time)) {
            $next_day     = $current_time;
            $max_attempts = 14; // zabezpieczenie
            do {
                $next_day = strtotime('+1 day', $next_day);
            } while ($is_day_blocked($next_day) && $max_attempts-- > 0);

            $next_day_name = strtolower(date('l', $next_day));
            $cutoff_time   = $get_cutoff_for_timestamp($next_day);
            $seconds_left  = $cutoff_time - $current_time;
            if ($context === 'shortcode') {
                $message = '<div style="text-align: center;"><i style="color:#3CBD00; font-size:14px;" class="fa-solid fa-check"></i> <span style="color:#3CBD00; font-size:14px; font-weight:500;">Na stanie.</span> <span style="color:#b6bfc7; font-size:14px; font-weight:500;">Zamów w ciągu</span> <span class="wst-countdown" style="color:#fff; font-size:14px; font-weight:600;" data-seconds="' . $seconds_left . '"></span> <span style="color:#b6bfc7; font-size:14px; font-weight:500;">a wyślemy</span> <span style="color:#fff; font-size:14px; font-weight:600;">' . $days_display[$next_day_name] . '</span></div>';
            } else {
                // Bez ikony – ta będzie dodawana na etapie wyświetlania
                $message = 'Zamów w ciągu <span class="wst-countdown" data-seconds="' . $seconds_left . '"></span>, a wyślemy ' . $days_display[$next_day_name] . '!';
            }
        } else {
            // Dzisiaj jest dniem wysyłki i nie minęła jeszcze godzina graniczna
            $cutoff_time  = $today_cutoff;
            $seconds_left = $cutoff_time - $current_time;
            if ($context === 'shortcode') {
                $message = '<div style="text-align: center;"><i style="color:#3CBD00; font-size:14px;" class="fa-solid fa-check"></i> <span style="color:#3CBD00; font-size:14px; font-weight:500;">Na stanie.</span> <span style="color:#b6bfc7; font-size:14px; font-weight:500;">Zamów w ciągu</span> <span class="wst-countdown" style="color:#fff; font-size:14px; font-weight:600;" data-seconds="' . $seconds_left . '"></span> <span style="color:#b6bfc7; font-size:14px; font-weight:500;">a wyślemy</span> <span style="color:#fff; font-size:14px; font-weight:600;">jeszcze dzisiaj</span></div>';
            } else {
                // Bez ikony – ta będzie dodawana na etapie wyświetlania
                $message = 'Zamów w ciągu <span class="wst-countdown" data-seconds="' . $seconds_left . '"></span>, a wyślemy jeszcze dzisiaj!';
            }
        }

    return $message;
}

// Shortcode for shipping counter text
add_shortcode('shipping_counter_text', 'wst_shipping_counter_text');
function wst_shipping_counter_text() {
    $message = wst_get_shipping_message('shortcode');
    return '' . $message . '';
}

// Display on product page
add_action('woocommerce_after_add_to_cart_form', 'wst_display_product_shipping_time', 25);
function wst_display_product_shipping_time() {
    // Nie wyświetlaj bannera na stronie produktu o ID 149642 ani jego wariantów
    if ( function_exists( 'wc_get_product' ) ) {
        global $product;

        if ( $product instanceof WC_Product ) {
            $excluded_parent_id = 149642;
            $product_id         = $product->get_id();
            $parent_id          = $product->get_parent_id();

            if ( $product_id == $excluded_parent_id || $parent_id == $excluded_parent_id ) {
                return;
            }
        }
    }

    $message = wst_get_shipping_message();

    $custom_enabled = get_option('wst_custom_message_enabled', '0');
    $icon           = '<span class="wst-time-icon" aria-hidden="true"></span>';

    // Dla automatycznego komunikatu delikatnie podmieniamy tylko początek,
    // dla własnego komunikatu nie ruszamy treści.
    if ($custom_enabled !== '1') {
        if (strpos($message, 'Zamów w ciągu') === 0) {
            $message = 'Zamów ten produkt' . substr($message, strlen('Zamów'));
        }
    }

    // Ikona SVG zawsze na początku, niezależnie od trybu
    $message = $icon . ' ' . $message;

    echo '<div class="wst-shipping-time">' . $message . '</div>';
}

// Display in cart
add_action('woocommerce_after_cart_table', 'wst_display_cart_shipping_time');
function wst_display_cart_shipping_time() {
    // Logika wykluczania produktu 149642 i jego wariantów:
    // - jeśli w koszyku jest tylko ten produkt / jego warianty -> NIE wyświetlaj bannera
    // - jeśli w koszyku są inne produkty razem z 149642 / wariantami -> wyświetl jak dotychczas
    if ( function_exists( 'WC' ) && WC()->cart ) {
        $excluded_parent_id = 149642;
        $has_excluded       = false;
        $has_other          = false;

        foreach ( WC()->cart->get_cart() as $cart_item ) {
            if ( empty( $cart_item['data'] ) ) {
                continue;
            }

            $product    = $cart_item['data'];
            $product_id = $product->get_id();
            $parent_id  = $product->get_parent_id();

            if ( $product_id == $excluded_parent_id || $parent_id == $excluded_parent_id ) {
                $has_excluded = true;
            } else {
                $has_other = true;
            }

            if ( $has_excluded && $has_other ) {
                break; // mamy już pełną informację
            }
        }

        // Jeśli w koszyku są tylko produkty wykluczone (149642 i jego warianty) – nie wyświetlamy bannera
        if ( $has_excluded && ! $has_other ) {
            return;
        }
    }

    $message = wst_get_shipping_message();

    $custom_enabled = get_option('wst_custom_message_enabled', '0');
    $icon           = '<span class="wst-time-icon" aria-hidden="true"></span>';

    if ($custom_enabled !== '1') {
        if (strpos($message, 'Zamów w ciągu') === 0) {
            $message = 'Złóż zamówienie' . substr($message, strlen('Zamów'));
        }
    }

    // Ikona SVG zawsze na początku, niezależnie od trybu
    $message = $icon . ' ' . $message;

    echo '<div class="wst-shipping-time">' . $message . '</div>';
}
// Display in checkout
add_action('woocommerce_review_order_before_payment', 'wst_display_checkout_shipping_time');
function wst_display_checkout_shipping_time() {
    // Zasada taka sama jak w koszyku:
    // - jeśli w koszyku jest tylko produkt 149642 / jego warianty -> NIE wyświetlaj bannera
    // - jeśli są też inne produkty -> wyświetlaj normalnie
    if ( function_exists( 'WC' ) && WC()->cart ) {
        $excluded_parent_id = 149642;
        $has_excluded       = false;
        $has_other          = false;

        foreach ( WC()->cart->get_cart() as $cart_item ) {
            if ( empty( $cart_item['data'] ) ) {
                continue;
            }

            $product    = $cart_item['data'];
            $product_id = $product->get_id();
            $parent_id  = $product->get_parent_id();

            if ( $product_id == $excluded_parent_id || $parent_id == $excluded_parent_id ) {
                $has_excluded = true;
            } else {
                $has_other = true;
            }

            if ( $has_excluded && $has_other ) {
                break;
            }
        }

        if ( $has_excluded && ! $has_other ) {
            return;
        }
    }

    $message = wst_get_shipping_message();

    // Tak samo jak na produkcie / w koszyku:
    // - gdy własny komunikat jest włączony, nie dotykamy treści
    // - gdy jest wyłączony, delikatnie podmieniamy tylko początek "Zamów w ciągu"
    $custom_enabled = get_option('wst_custom_message_enabled', '0');
    $icon           = '<span class="wst-time-icon" aria-hidden="true"></span>';

    if ($custom_enabled !== '1') {
        if (strpos($message, 'Zamów w ciągu') === 0) {
            $message = 'Złóż zamówienie' . substr($message, strlen('Zamów'));
        }
    }

    // Ikona SVG zawsze na początku, niezależnie od trybu
    $message = $icon . ' ' . $message;

    echo '<div class="wst-shipping-time">' . $message . '</div>';
}

// Frontend JavaScript and styles
add_action('wp_enqueue_scripts', 'wst_enqueue_scripts');
function wst_enqueue_scripts() {
    if (is_product() || is_cart() || is_checkout() || has_shortcode(get_the_content(), 'shipping_counter_text')) {
        wp_enqueue_script('wst-countdown', plugin_dir_url(__FILE__) . 'wst-countdown.js', array('jquery'), '1.1', true);
        wp_enqueue_style('wst-styles', plugin_dir_url(__FILE__) . 'wst-styles.css?v=4', array(), '1.0');

        // Dynamiczna kolorystyka (obramowanie, tło, tekst, kolor licznika i ikony zegara)
        $custom_css = wst_build_color_css();
        if ($custom_css) {
            wp_add_inline_style('wst-styles', $custom_css);
        }

        // Enqueue Font Awesome for the shortcode icon
        wp_enqueue_style('font-awesome', 'https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css', array(), '6.4.2');
    }
}

// Register settings
add_action('admin_init', 'wst_register_settings');
function wst_register_settings() {
    register_setting('wst_settings', 'wst_cutoff_hour');
    register_setting('wst_settings', 'wst_cutoff_hours');
    register_setting('wst_settings', 'wst_active_days');
    register_setting('wst_settings', 'wst_custom_message_enabled');
    register_setting('wst_settings', 'wst_custom_message');
    register_setting('wst_settings', 'wst_blocked_dates');
    register_setting('wst_settings', 'wst_accent_color');
    register_setting('wst_settings', 'wst_text_color');
    register_setting('wst_settings', 'wst_background_color');
    register_setting('wst_settings', 'wst_border_color');
}

// Admin styles & scripts
add_action('admin_enqueue_scripts', 'wst_admin_enqueue_styles');
function wst_admin_enqueue_styles($hook_suffix) {
    if ($hook_suffix !== 'toplevel_page_wst_shipping_time') {
        return;
    }

    // Style panelu admina
    wp_enqueue_style('wst-admin-styles', plugin_dir_url(__FILE__) . 'wst-admin.css', [], '1.0.0');

    // Te same style i skrypty co na froncie, żeby podgląd był 1:1
    wp_enqueue_style('wst-styles', plugin_dir_url(__FILE__) . 'wst-styles.css?v=4', [], '1.0');

    // Dynamiczna kolorystyka (obramowanie, tło, tekst, kolor licznika i ikony zegara) również w zapleczu
    $custom_css = wst_build_color_css();
    if ($custom_css) {
        wp_add_inline_style('wst-styles', $custom_css);
    }

    wp_enqueue_style('font-awesome', 'https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css', [], '6.4.2');
    wp_enqueue_script('wst-countdown', plugin_dir_url(__FILE__) . 'wst-countdown.js', array('jquery'), '1.1', true);
}

// AJAX: podgląd komunikatu z symulowaną datą/godziną
add_action('wp_ajax_wst_preview_message', 'wst_ajax_preview_message');
function wst_ajax_preview_message() {
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['message' => 'Brak uprawnień']);
    }

    check_ajax_referer('wst_preview_nonce', 'nonce');

    $date = isset($_POST['date']) ? sanitize_text_field(wp_unslash($_POST['date'])) : '';
    $time = isset($_POST['time']) ? sanitize_text_field(wp_unslash($_POST['time'])) : '';

    $timestamp = null;
    if ($date && $time) {
        // Chcemy, żeby podgląd liczył czas dokładnie tak jak wtyczka,
        // czyli względem current_time('timestamp').
        $now_wp_ts = current_time('timestamp');

        // Zamieniamy aktualny "blog time" na string i z powrotem na timestamp,
        // żeby użyć tej samej strefy / logiki co reszta wtyczki.
        $now_local_str   = date('Y-m-d H:i', $now_wp_ts);
        $now_for_math_ts = strtotime($now_local_str);

        $target_ts = strtotime($date . ' ' . $time);

        if ($now_for_math_ts && $target_ts) {
            $diff      = $target_ts - $now_for_math_ts;
            $timestamp = $now_wp_ts + $diff;
        }
    }

    $message = wst_get_shipping_message('general', $timestamp);

    $custom_enabled = get_option('wst_custom_message_enabled', '0');
    $icon           = '<span class="wst-time-icon" aria-hidden="true"></span>';

    if ($custom_enabled !== '1') {
        if (strpos($message, 'Zamów w ciągu') === 0) {
            $message = 'Zamów ten produkt' . substr($message, strlen('Zamów'));
        }
    }

    // Ikona zawsze na początku, również w podglądzie AJAX
    $message = $icon . ' ' . $message;

    $html = '<div class="woocommerce-cart"><div class="wst-shipping-time">' . $message . '</div></div>';

    wp_send_json_success(['html' => $html]);
}

// Budowa CSS kolorystyki (akcent, tekst, tło, obramowanie, ikona)
function wst_build_color_css() {
    $accent_color     = get_option('wst_accent_color', '#c71630');
    $text_color       = get_option('wst_text_color', '#111827');
    $background_color = get_option('wst_background_color', '#ffffff');
    $border_color     = get_option('wst_border_color', '#e2e2e2');

    $accent = esc_attr($accent_color ?: '#c71630');
    $text   = esc_attr($text_color ?: '#111827');
    $bg     = esc_attr($background_color ?: '#ffffff');
    $border = esc_attr($border_color ?: '#e2e2e2');

    $css  = '.wst-shipping-time, .woocommerce-cart .wst-shipping-time, .woocommerce-checkout .wst-shipping-time{';
    $css .= 'border-left-color:' . $accent . ' !important;';
    $css .= 'border-top-color:' . $border . ' !important;';
    $css .= 'border-right-color:' . $border . ' !important;';
    $css .= 'border-bottom-color:' . $border . ' !important;';
    $css .= 'background-color:' . $bg . ' !important;';
    $css .= 'color:' . $text . ' !important;';
    $css .= '}';

    $css .= '.wst-countdown{color:' . $accent . ' !important;}';

    $svg_tinted  = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="' . $accent . '"><path d="M12 2a9 9 0 1 0 9 9 9.01 9.01 0 0 0-9-9Zm0 16a7 7 0 1 1 7-7 7.01 7.01 0 0 1-7 7Zm.5-11h-1v5l4.25 2.52.5-.86-3.75-2.21Z"/></svg>';
    $data_uri   = 'data:image/svg+xml;base64,' . base64_encode($svg_tinted);
    $css       .= '.wst-time-icon{background-image:url(' . $data_uri . ');}';

    return $css;
}
?>
