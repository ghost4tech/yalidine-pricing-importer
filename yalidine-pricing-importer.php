<?php
/**
 * Plugin Name: Yalidine Pricing Importer
 * Description: A simple interface to fetch shipping costs from Yalidine API for all wilayas.
 * Version: 1.0.0
 * Author: Your Name
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly
}

class Yalidine_Pricing_Importer {

    public function __construct() {
        add_action( 'admin_menu', array( $this, 'add_plugin_page' ) );
        add_action( 'wp_ajax_yalidine_get_fees', array( $this, 'handle_ajax_request' ) );
    }

    public function add_plugin_page() {
        add_menu_page(
            'Yalidine Pricing',
            'Yalidine Pricing',
            'manage_options',
            'yalidine-pricing-importer',
            array( $this, 'create_admin_page' ),
            'dashicons-cart',
            99
        );
    }

    public function create_admin_page() {
        $wilayas = $this->get_wilayas();
        ?>
        <div class="wrap">
            <h1>Yalidine Pricing Importer</h1>
            <p>Enter your API credentials to fetch shipping rates for all wilayas.</p>

            <div class="card" style="max-width: 800px; padding: 20px; margin-top: 20px;">
                <h2 class="title">API Configuration</h2>
                <form id="yalidine-pricing-form">
                    <?php wp_nonce_field( 'yalidine_pricing_nonce', 'pricing_nonce' ); ?>
                    <table class="form-table">
                        <tr valign="top">
                            <th scope="row">API ID</th>
                            <td><input type="text" id="api_id" name="api_id" class="regular-text" placeholder="Your API ID" required /></td>
                        </tr>
                        <tr valign="top">
                            <th scope="row">API Token</th>
                            <td><input type="text" id="api_token" name="api_token" class="regular-text" placeholder="Your API Token" required /></td>
                        </tr>
                        <tr valign="top">
                            <th scope="row">From Wilaya</th>
                            <td>
                                <select id="from_wilaya" name="from_wilaya" class="regular-text">
                                    <?php foreach ( $wilayas as $id => $name ) : ?>
                                        <option value="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $name ); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                        </tr>
                    </table>
                    <p class="submit">
                        <button type="submit" class="button button-primary" id="fetch-rates-btn">Fetch All Rates</button>
                        <button type="button" class="button" id="export-json-btn" disabled>Export JSON</button>
                    </p>
                </form>

                <div id="progress-container" style="display: none; margin-top: 20px;">
                    <p>Fetching rates... <span id="progress-text">0/58</span></p>
                    <div style="background-color: #f1f1f1; border-radius: 4px; overflow: hidden;">
                        <div id="progress-bar" style="width: 0%; height: 20px; background-color: #2271b1; transition: width 0.3s;"></div>
                    </div>
                </div>
            </div>

            <div id="results-container" style="margin-top: 20px; display: none;">
                <h2>Shipping Rates</h2>
                <table class="wp-list-table widefat fixed striped">
                    <thead>
                        <tr>
                            <th>Wilaya ID</th>
                            <th>Wilaya Name</th>
                            <th>Home Fee</th>
                            <th>Desk Fee</th>
                            <th>Return Fee</th>
                            <th>Zone</th>
                        </tr>
                    </thead>
                    <tbody id="rates-table-body">
                        <!-- Rows will be added here via JS -->
                    </tbody>
                </table>
            </div>
        </div>

        <style>
            /* Simple premium-ish styles */
            .card {
                background: #fff;
                border: 1px solid #ccd0d4;
                box-shadow: 0 1px 1px rgba(0,0,0,.04);
            }
            .title { margin-top: 0; }
        </style>

        <script>
        jQuery(document).ready(function($) {
            const wilayas = <?php echo json_encode( $wilayas ); ?>;
            const wilayaIds = Object.keys(wilayas);
            let results = [];
            let isFetching = false;

            $('#yalidine-pricing-form').on('submit', function(e) {
                e.preventDefault();
                if (isFetching) return;

                const apiId = $('#api_id').val();
                const apiToken = $('#api_token').val();
                const fromWilaya = $('#from_wilaya').val();

                if (!apiId || !apiToken) {
                    alert('Please enter API credentials.');
                    return;
                }

                // Reset
                results = [];
                $('#rates-table-body').empty();
                $('#results-container').show();
                $('#progress-container').show();
                $('#fetch-rates-btn').prop('disabled', true);
                $('#export-json-btn').prop('disabled', true);
                isFetching = true;

                // Create batches
                const batchSize = 10;
                const batches = [];
                for (let i = 0; i < wilayaIds.length; i += batchSize) {
                    batches.push(wilayaIds.slice(i, i + batchSize));
                }

                fetchNextBatch(apiId, apiToken, fromWilaya, batches, 0);
            });

            $('#export-json-btn').on('click', function() {
                exportJSON();
            });

            function fetchNextBatch(apiId, apiToken, fromWilaya, batches, batchIndex) {
                 if (batchIndex >= batches.length) {
                    finishFetching();
                    return;
                }

                const batchIds = batches[batchIndex];
                
                // Update progress
                let processedCount = 0;
                for(let i=0; i<batchIndex; i++) processedCount += batches[i].length;
                const progressPercent = Math.round(((processedCount) / wilayaIds.length) * 100);
                $('#progress-text').text(`${processedCount}/${wilayaIds.length}`);
                $('#progress-bar').css('width', `${progressPercent}%`);

                $.ajax({
                    url: ajaxurl,
                    method: 'POST',
                    data: {
                        action: 'yalidine_get_fees',
                        security: $('#pricing_nonce').val(),
                        api_id: apiId,
                        api_token: apiToken,
                        from_wilaya: fromWilaya,
                        to_wilayas: batchIds
                    },
                    success: function(response) {
                        if (response.success) {
                            const resultsArray = response.data;
                            if (Array.isArray(resultsArray)) {
                                resultsArray.forEach(function(item) {
                                    if (item.error) {
                                         addErrorRow(item.to_wilaya_id, wilayas[item.to_wilaya_id], item.error);
                                    } else {
                                         addResultRow(item);
                                    }
                                });
                            } else {
                                console.error('Unexpected format', response);
                            }
                        } else {
                            console.error('Batch error', response);
                             batchIds.forEach(id => addErrorRow(id, wilayas[id], response.data || 'Batch Failed'));
                        }
                    },
                    error: function() {
                        batchIds.forEach(id => addErrorRow(id, wilayas[id], 'Network error'));
                    },
                    complete: function() {
                        setTimeout(function() {
                            fetchNextBatch(apiId, apiToken, fromWilaya, batches, batchIndex + 1);
                        }, 100); 
                    }
                });
            }

            function finishFetching() {
                isFetching = false;
                $('#fetch-rates-btn').prop('disabled', false);
                $('#export-json-btn').prop('disabled', false);
                alert('Fetching complete! You can now export the JSON.');
            }

            function exportJSON() {
                const exportData = results.map(function(item) {
                    const id = parseInt(item.to_wilaya_id);
                    const stateName = wilayas[id] || (pad2(id) + " " + item.to_wilaya_name);
                    const stateId = "DZ-" + pad2(id);
                    
                    let homeCost = 0;
                    let deskCost = 0;
                    
                    if (item.per_commune) {
                        const firstCommuneKey = Object.keys(item.per_commune)[0];
                        if (firstCommuneKey) {
                            const c = item.per_commune[firstCommuneKey];
                            homeCost = c.express_home || 0;
                            deskCost = c.express_desk || 0;
                        }
                    }

                    const cities = [];
                    if (item.per_commune) {
                        let cityIndex = 0;
                        Object.keys(item.per_commune).forEach(function(key) {
                            const comm = item.per_commune[key];
                            cities.push({
                                "id": cityIndex, 
                                "name": comm.commune_name,
                                "active": true,
                                "costs": {
                                    "home_delivery": comm.express_home || homeCost,
                                    "office_delivery": comm.express_desk || deskCost
                                }
                            });
                            cityIndex++;
                        });
                    }

                    return {
                        "stateId": stateId,
                        "stateName": stateName,
                        "active": true,
                        "costs": {
                            "home_delivery": homeCost,
                            "office_delivery": deskCost
                        },
                        "cities": cities
                    };
                });

                const dataStr = "data:text/json;charset=utf-8," + encodeURIComponent(JSON.stringify(exportData, null, 2));
                const downloadAnchorNode = document.createElement('a');
                downloadAnchorNode.setAttribute("href", dataStr);
                downloadAnchorNode.setAttribute("download", "shipping_costs.json");
                document.body.appendChild(downloadAnchorNode);
                downloadAnchorNode.click();
                downloadAnchorNode.remove();
            }

            function pad2(num) {
                return (num < 10 ? '0' : '') + num;
            }

            function addResultRow(data) {
                results.push(data);
                
                let homeFee = '-';
                let deskFee = '-';
                
                if (data.per_commune) {
                    const firstCommuneKey = Object.keys(data.per_commune)[0];
                    if (firstCommuneKey) {
                        const communeData = data.per_commune[firstCommuneKey];
                        homeFee = communeData.express_home || '-';
                        deskFee = communeData.express_desk || '-';
                    }
                }

                const row = `
                    <tr>
                        <td>${data.to_wilaya_id || '-'}</td>
                        <td>${data.to_wilaya_name || '-'}</td>
                        <td>${homeFee}</td>
                        <td>${deskFee}</td>
                        <td>${data.retour_fee || '-'}</td>
                        <td>${data.zone || '-'}</td>
                    </tr>
                `;
                $('#rates-table-body').append(row);
            }

            function addErrorRow(id, name, error) {
                 const row = `
                    <tr style="background-color: #ffebee;">
                        <td>${id}</td>
                        <td>${name}</td>
                        <td colspan="4">Error: ${error}</td>
                    </tr>
                `;
                $('#rates-table-body').append(row);
            }
        });
        </script>
        <?php
    }

    public function handle_ajax_request() {
        check_ajax_referer( 'yalidine_pricing_nonce', 'security' );

        $api_id = isset( $_POST['api_id'] ) ? sanitize_text_field( $_POST['api_id'] ) : '';
        $api_token = isset( $_POST['api_token'] ) ? sanitize_text_field( $_POST['api_token'] ) : '';
        $from_wilaya = isset( $_POST['from_wilaya'] ) ? sanitize_text_field( $_POST['from_wilaya'] ) : '';
        
        // Handle single or batch
        $to_wilayas = array();
        if ( isset( $_POST['to_wilayas'] ) && is_array( $_POST['to_wilayas'] ) ) {
            $to_wilayas = array_map( 'sanitize_text_field', $_POST['to_wilayas'] );
        } elseif ( isset( $_POST['to_wilaya'] ) ) {
            $to_wilayas[] = sanitize_text_field( $_POST['to_wilaya'] );
        }

        if ( empty( $api_id ) || empty( $api_token ) || empty( $from_wilaya ) || empty( $to_wilayas ) ) {
            wp_send_json_error( 'Missing parameters' );
        }

        // Increase time limit for batch processing
        set_time_limit(0);

        $results = array();

        foreach ( $to_wilayas as $to_id ) {
            $url = "https://api.yalidine.app/v1/fees/?from_wilaya_id={$from_wilaya}&to_wilaya_id={$to_id}";
            
            $args = array(
                'headers' => array(
                    'X-API-ID'    => $api_id,
                    'X-API-TOKEN' => $api_token,
                ),
                'timeout' => 15,
            );

            $response = wp_remote_get( $url, $args );

            if ( is_wp_error( $response ) ) {
                $results[] = array(
                    'to_wilaya_id' => $to_id,
                    'error' => $response->get_error_message()
                );
                continue;
            }

            $body = wp_remote_retrieve_body( $response );
            $data = json_decode( $body, true );

            if ( is_array( $data ) ) {
                $data['to_wilaya_id'] = $to_id;
                $results[] = $data;
            } else {
                 $results[] = array(
                    'to_wilaya_id' => $to_id,
                    'error' => 'Invalid API response'
                );
            }
        }
        
        wp_send_json_success( $results );
    }

    private function get_wilayas() {
        return array(
            1 => '01 Adrar - أدرار', 
            2 => '02 Chlef - الشلف', 
            3 => '03 Laghouat - الأغواط', 
            4 => '04 Oum El Bouaghi - أم البواقي', 
            5 => '05 Batna - باتنة', 
            6 => '06 Béjaïa - بجاية', 
            7 => '07 Biskra - بسكرة', 
            8 => '08 Bechar - بشار', 
            9 => '09 Blida - البليدة', 
            10 => '10 Bouira - البويرة',
            11 => '11 Tamanrasset - تمنراست', 
            12 => '12 Tébessa - تبسة', 
            13 => '13 Tlemcen - تلمسان', 
            14 => '14 Tiaret - تيارت', 
            15 => '15 Tizi Ouzou - تيزي وزو', 
            16 => '16 Alger - الجزائر', 
            17 => '17 Djelfa - الجلفة', 
            18 => '18 Jijel - جيجل', 
            19 => '19 Sétif - سطيف', 
            20 => '20 Saïda - سعيدة',
            21 => '21 Skikda - سكيكدة', 
            22 => '22 Sidi Bel Abbès - سيدي بلعباس', 
            23 => '23 Annaba - عنابة', 
            24 => '24 Guelma - قالمة', 
            25 => '25 Constantine - قسنطينة', 
            26 => '26 Médéa - المدية', 
            27 => '27 Mostaganem - مستغانم', 
            28 => '28 MSila - مسيلة', 
            29 => '29 Mascara - معسكر', 
            30 => '30 Ouargla - ورقلة',
            31 => '31 Oran - وهران', 
            32 => '32 El Bayadh - البيض', 
            33 => '33 Illizi - إليزي', 
            34 => '34 Bordj Bou Arreridj - برج بوعريريج', 
            35 => '35 Boumerdès - بومرداس', 
            36 => '36 El Tarf - الطارف', 
            37 => '37 Tindouf - تندوف', 
            38 => '38 Tissemsilt - تيسمسيلت', 
            39 => '39 Eloued - الوادي', 
            40 => '40 Khenchela - خنشلة',
            41 => '41 Souk Ahras - سوق أهراس', 
            42 => '42 Tipaza - تيبازة', 
            43 => '43 Mila - ميلة', 
            44 => '44 Aïn Defla - عين الدفلى', 
            45 => '45 Naâma - النعامة', 
            46 => '46 Aïn Témouchent - عين تموشنت', 
            47 => '47 Ghardaïa - غرداية', 
            48 => '48 Relizane - غليزان',
            49 => '49 Timimoun - تيميمون', 
            50 => '50 Bordj Baji Mokhtar - برج باجي مختار', 
            51 => '51 Ouled Djellal - أولاد جلال', 
            52 => '52 Béni Abbès - بني عباس', 
            53 => '53 Aïn Salah - عين صالح', 
            54 => '54 In Guezzam - عين قزام', 
            55 => '55 Touggourt - تقرت', 
            56 => '56 Djanet - جانت', 
            57 => '57 El MGhair - المغير', 
            58 => '58 El Menia - المنيعة'
        );
    }
}

new Yalidine_Pricing_Importer();
