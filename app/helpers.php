<?php

if (!function_exists('translate_name')) {
    /**
     * Dịch tên từ tiếng Anh sang tiếng Việt
     *
     * @param string $text
     * @return string
     */
    function translate_name(string $text): string
    {
        $dictionary = [
            'Unlimited'     => 'Không giới hạn',
            'Package'       => 'Gói',
            'United States' => 'Hoa Kỳ',
            'USA'           => 'Mỹ',
            'Korea'   => 'Hàn Quốc',
            'Japan'         => 'Nhật Bản',
            'Vietnam'       => 'Việt Nam',
            'Thailand'      => 'Thái Lan',
            'Singapore'     => 'Singapore',
            'Malaysia'      => 'Malaysia',
            'Europe'        => 'Châu Âu',
            'China'         => 'Trung Quốc',
            'Asia'          => 'Châu Á',
            'Days'          => 'Ngày',
            'Day'           => 'Ngày',
            'Data'          => 'Dữ liệu',
            'GB'            => 'GB',
            'eSIM'          => 'eSIM',
            "Afghanistan" => "Afghanistan",
            "Albania" => "Albania",
            "Algeria" => "Algeria",
            "American Samoa" => "Samoa thuộc Mỹ",
            "Andorra" => "Andorra",
            "Angola" => "Angola",
            "Anguilla" => "Anguilla",
            "Antarctica" => "Nam Cực",
            "Antigua and Barbuda" => "Antigua và Barbuda",
            "Argentina" => "Argentina",
            "Armenia" => "Armenia",
            "Aruba" => "Aruba",
            "Australia" => "Úc",
            "Austria" => "Áo",
            "Azerbaijan" => "Azerbaijan",
            "Bahamas" => "Bahamas",
            "Bahrain" => "Bahrain",
            "Bangladesh" => "Bangladesh",
            "Barbados" => "Barbados",
            "Belarus" => "Belarus",
            "Belgium" => "Bỉ",
            "Belize" => "Belize",
            "Benin" => "Benin",
            "Bermuda" => "Bermuda",
            "Bhutan" => "Bhutan",
            "Bolivia" => "Bolivia",
            "Bosnia and Herzegovina" => "Bosnia và Herzegovina",
            "Botswana" => "Botswana",
            "Brazil" => "Brazil",
            "Brunei" => "Brunei",
            "Bulgaria" => "Bulgaria",
            "Burkina Faso" => "Burkina Faso",
            "Burundi" => "Burundi",
            "Cambodia" => "Campuchia",
            "Cameroon" => "Cameroon",
            "Canada" => "Canada",
            "Cape Verde" => "Cape Verde",
            "Central African Republic" => "Cộng hòa Trung Phi",
            "Chad" => "Chad",
            "Chile" => "Chile",
            "Colombia" => "Colombia",
            "Comoros" => "Comoros",
            "Congo" => "Cộng hòa Congo",
            "Costa Rica" => "Costa Rica",
            "Croatia" => "Croatia",
            "Cuba" => "Cuba",
            "Cyprus" => "Síp",
            "Czechia" => "Séc",
            "Denmark" => "Đan Mạch",
            "Djibouti" => "Djibouti",
            "Dominica" => "Dominica",
            "Dominican Republic" => "Cộng hòa Dominica",
            "Ecuador" => "Ecuador",
            "Egypt" => "Ai Cập",
            "El Salvador" => "El Salvador",
            "Estonia" => "Estonia",
            "Eswatini" => "Eswatini",
            "Ethiopia" => "Ethiopia",
            "Fiji" => "Fiji",
            "Finland" => "Phần Lan",
            "France" => "Pháp",
            "Gabon" => "Gabon",
            "Gambia" => "Gambia",
            "Georgia" => "Georgia",
            "Germany" => "Đức",
            "Ghana" => "Ghana",
            "Greece" => "Hy Lạp",
            "Greenland" => "Greenland",
            "Grenada" => "Grenada",
            "Guatemala" => "Guatemala",
            "Guinea" => "Guinea",
            "Guinea-Bissau" => "Guinea-Bissau",
            "Guyana" => "Guyana",
            "Haiti" => "Haiti",
            "Honduras" => "Honduras",
            "Hong Kong" => "Hồng Kông",
            "Hungary" => "Hungary",
            "Iceland" => "Iceland",
            "India" => "Ấn Độ",
            "Indonesia" => "Indonesia",
            "Iran" => "Iran",
            "Iraq" => "Iraq",
            "Ireland" => "Ireland",
            "Israel" => "Israel",
            "Italy" => "Ý",
            "Jamaica" => "Jamaica",
            "Jordan" => "Jordan",
            "Kazakhstan" => "Kazakhstan",
            "Kenya" => "Kenya",
            "Kuwait" => "Kuwait",
            "Kyrgyzstan" => "Kyrgyzstan",
            "Laos" => "Lào",
            "Latvia" => "Latvia",
            "Lebanon" => "Lebanon",
            "Lesotho" => "Lesotho",
            "Liberia" => "Liberia",
            "Libya" => "Libya",
            "Liechtenstein" => "Liechtenstein",
            "Lithuania" => "Lithuania",
            "Luxembourg" => "Luxembourg",
            "Macau" => "Ma Cao",
            "Madagascar" => "Madagascar",
            "Malawi" => "Malawi",
            "Maldives" => "Maldives",
            "Mali" => "Mali",
            "Malta" => "Malta",
            "Mexico" => "Mexico",
            "Moldova" => "Moldova",
            "Monaco" => "Monaco",
            "Mongolia" => "Mông Cổ",
            "Montenegro" => "Montenegro",
            "Morocco" => "Maroc",
            "Mozambique" => "Mozambique",
            "Myanmar" => "Myanmar",
            "Namibia" => "Namibia",
            "Nepal" => "Nepal",
            "Netherlands" => "Hà Lan",
            "New Zealand" => "New Zealand",
            "Nicaragua" => "Nicaragua",
            "Niger" => "Niger",
            "Nigeria" => "Nigeria",
            "North Macedonia" => "Bắc Macedonia",
            "Norway" => "Na Uy",
            "Oman" => "Oman",
            "Pakistan" => "Pakistan",
            "Palau" => "Palau",
            "Palestine" => "Palestine",
            "Panama" => "Panama",
            "Papua New Guinea" => "Papua New Guinea",
            "Paraguay" => "Paraguay",
            "Peru" => "Peru",
            "Philippines" => "Philippines",
            "Poland" => "Ba Lan",
            "Portugal" => "Bồ Đào Nha",
            "Qatar" => "Qatar",
            "Romania" => "Romania",
            "Russia" => "Nga",
            "Rwanda" => "Rwanda",
            "Saudi Arabia" => "Ả Rập Xê Út",
            "Senegal" => "Senegal",
            "Serbia" => "Serbia",
            "Seychelles" => "Seychelles",
            "Sierra Leone" => "Sierra Leone",
            "Slovakia" => "Slovakia",
            "Slovenia" => "Slovenia",
            "Somalia" => "Somalia",
            "South Africa" => "Nam Phi",
            "South Sudan" => "Nam Sudan",
            "Spain" => "Tây Ban Nha",
            "Sri Lanka" => "Sri Lanka",
            "Sudan" => "Sudan",
            "Suriname" => "Suriname",
            "Sweden" => "Thụy Điển",
            "Switzerland" => "Thụy Sĩ",
            "Syria" => "Syria",
            "Taiwan" => "Đài Loan",
            "Tajikistan" => "Tajikistan",
            "Tanzania" => "Tanzania",
            "Togo" => "Togo",
            "Trinidad and Tobago" => "Trinidad và Tobago",
            "Tunisia" => "Tunisia",
            "Turkey" => "Thổ Nhĩ Kỳ",
            "Turkmenistan" => "Turkmenistan",
            "Uganda" => "Uganda",
            "Ukraine" => "Ukraine",
            "United Arab Emirates" => "UAE",
            "United Kingdom" => "Anh",
            "Uruguay" => "Uruguay",
            "Uzbekistan" => "Uzbekistan",
            "Vanuatu" => "Vanuatu",
            "Vatican City" => "Vatican",
            "Venezuela" => "Venezuela",
            "Yemen" => "Yemen",
            "Zambia" => "Zambia",
            "Zimbabwe" => "Zimbabwe",
            'SIM' => 'SIM',
            'eSIM' => 'eSIM',
            'Data' => 'Dữ liệu',
            'Unlimited' => 'Không giới hạn',
            'Day' => 'Ngày',
            'Days' => 'Ngày',
            'GB' => 'GB',
            'MB' => 'MB',
            'Internet' => 'Internet',
            'Mobile Data' => 'Dữ liệu di động',
            'Hotspot' => 'Phát wifi',
            'No Expiry' => 'Không hết hạn',
            'Valid' => 'Có hiệu lực',
            'Validity' => 'Thời hạn',
            'Plan' => 'Gói',
            'Package' => 'Gói',
            'Roaming' => 'Chuyển vùng',
            'Local' => 'Nội địa',
            'Travel' => 'Du lịch',
            'Tourist' => 'Khách du lịch',
            'Activation' => 'Kích hoạt',
            'Activate' => 'Kích hoạt',
            'QR Code' => 'Mã QR',
            'Instant' => 'Ngay lập tức',
            'Coverage' => 'Phủ sóng',
            'Speed' => 'Tốc độ',
            'High Speed' => 'Tốc độ cao',
            'Throttled Speed' => 'Tốc độ giới hạn',
            'Network' => 'Mạng',
            'Carrier' => 'Nhà mạng',
            'Operator' => 'Nhà cung cấp',
            'Support' => 'Hỗ trợ',
            'Support 5G' => 'Hỗ trợ 5G',
            'Support 4G' => 'Hỗ trợ 4G',
            'Multi-country' => 'Nhiều quốc gia',
            'Single-country' => 'Một quốc gia',
            'Europe' => 'Châu Âu',
            'Asia' => 'Châu Á',
            'America' => 'Châu Mỹ',
            'USA' => 'Mỹ',
            'USAA' => 'Mỹ',
            'United Kingdom' => 'Vương quốc Anh',
            'South Korea' => 'Hàn Quốc',
            'Japan' => 'Nhật Bản',
            'China' => 'Trung Quốc',
            'Thailand' => 'Thái Lan',
            'Vietnam' => 'Việt Nam',
            'Australia' => 'Úc',
            'UAE' => 'UAE',
            'Saudi Arabia' => 'Ả Rập Xê Út',
            'Expire' => 'Hết hạn',
            'Top-up' => 'Nạp tiền',
            'Recharge' => 'Nạp lại',
            'Dual SIM' => 'SIM kép',
            'Prepaid' => 'Trả trước',
            'Postpaid' => 'Trả sau',
            'Region' => 'Khu vực',
            'Country' => 'Quốc gia',
            'City' => 'Thành phố',
            'Included' => 'Đã bao gồm',
            'Available' => 'Có sẵn',
            'Install' => 'Cài đặt',
            'Compatible' => 'Tương thích',
            'Device' => 'Thiết bị',
            'Check Compatibility' => 'Kiểm tra tương thích',
            'Phone' => 'Điện thoại',
            'Tablet' => 'Máy tính bảng',
            'No Contract' => 'Không hợp đồng',
            'Subscription' => 'Gói thuê bao',
            'Pay-as-you-go' => 'Trả theo mức sử dụng',
            'Setup' => 'Cài đặt',
            'free receiving SMS' => 'Miễn phí nhận tin nhắn',
        ];

        // Sắp xếp key theo độ dài giảm dần (dài hơn sẽ thay trước)
        uksort($dictionary, function ($a, $b) {
            return strlen($b) - strlen($a);
        });

        foreach ($dictionary as $en => $vi) {
            $text = str_ireplace($en, $vi, $text);
        }

        return $text;
    }
}

if (!function_exists('generate_enc_str')) {
    /**
     * Tạo chuỗi mã hóa
     *
     * @param string $merchantId
     * @param string $deptID
     * @param string $email
     * @param string $pr_l
     * @param string $secretKey
     * @return string
     */
    function generate_enc_str($merchantId, $deptID, $email, $pr_l, $secretKey)
    {
        return sha1($merchantId . $deptID . $email . $pr_l . $secretKey);
    }
}



if (!function_exists('generate_enc_str_push_sim_number')) {
    /**
     * Tạo chuỗi mã hóa
     *
     * @param string $merchantId
     * @param string $deptID
     * @param string $email
     * @param string $pr_l
     * @param string $secretKey
     * @return string
     */
    function generate_enc_str_push_sim_number(string $merchantId, string $deptId, array $prodList, string $token): string
    {
        $contents = '';
        foreach ($prodList as $prod) {
            $contents .= $prod['wmproductId'] . $prod['day'] . $prod['simNum'];
        }

        return sha1($merchantId . $deptId . $contents . $token);
    }
}




if (!function_exists('generate_enc_str_for_qr_code')) {
    /**
     * Tạo chuỗi mã hóa
     *
     * @param string $merchantId
     * @param string $rcode
     * @param string $qrcodeType 
     * @param string $token
     * @return string
     */
    function generate_enc_str_for_qr_code(string $merchantId, string $rcode, string $qrcodeType, string $token): string
    {
        return sha1($merchantId . $rcode . $qrcodeType . $token);
    }
}




if (!function_exists('joytel_generate_enc_str_push_sim_number_to_physical_sim')) {
    /**
     * Tạo chuỗi mã hóa cho Joytel push sim number to physical sim
     *
     * @param string $customerCode
     * @param string $customerAuth
     * @param string $timestamp
     * @param array $prodList (expects first product to contain productCode, snCode, days)
     * @param string $orderTid
     * @return string
     */
    function joytel_generate_enc_str_push_sim_number_to_physical_sim(
        string $customerCode,
        string $customerAuth,
        string $timestamp,
        array $prodList,
        string $orderTid
    ): string {
        $contents = '';
        foreach ($prodList as $prod) {
            $contents .= $prod['productCode'] . $prod['snCode'] . $prod['days'];
        }

        $plainStr = $customerCode . $customerAuth . $timestamp . $contents . $orderTid;

        return sha1($plainStr);
    }
}


