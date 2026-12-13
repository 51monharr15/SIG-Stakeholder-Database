<?php // stakeholders/includes/countries.php — the fixed list of places a person or organisation can be in (added 2026-12-13)

/** Name => two-letter code, in the order shown. Includes the four UK nations, which mainstream lists leave out. */
function country_list(): array {
    static $list = null;
    if ($list !== null) return $list;
    $raw = 'Afghanistan AF|Albania AL|Algeria DZ|Andorra AD|Angola AO|Antigua and Barbuda AG|Argentina AR|Armenia AM|Australia AU|Austria AT|Azerbaijan AZ|Bahamas BS|Bahrain BH|Bangladesh BD|Barbados BB|Belarus BY|Belgium BE|Belize BZ|Benin BJ|Bermuda BM|Bhutan BT|Bolivia BO|Bosnia and Herzegovina BA|Botswana BW|Brazil BR|Brunei BN|Bulgaria BG|Burkina Faso BF|Burundi BI|Cabo Verde CV|Cambodia KH|Cameroon CM|Canada CA|Cayman Islands KY|Central African Republic CF|Chad TD|Chile CL|China CN|Colombia CO|Comoros KM|Congo CG|Costa Rica CR|Côte d\'Ivoire CI|Croatia HR|Cuba CU|Cyprus CY|Czechia CZ|Democratic Republic of the Congo CD|Denmark DK|Djibouti DJ|Dominica DM|Dominican Republic DO|Ecuador EC|Egypt EG|El Salvador SV|England GB-ENG|Equatorial Guinea GQ|Eritrea ER|Estonia EE|Eswatini SZ|Ethiopia ET|Falkland Islands FK|Faroe Islands FO|Fiji FJ|Finland FI|France FR|Gabon GA|Gambia GM|Georgia GE|Germany DE|Ghana GH|Gibraltar GI|Greece GR|Greenland GL|Grenada GD|Guatemala GT|Guernsey GG|Guinea GN|Guinea-Bissau GW|Guyana GY|Haiti HT|Honduras HN|Hong Kong HK|Hungary HU|Iceland IS|India IN|Indonesia ID|Iran IR|Iraq IQ|Ireland IE|Isle of Man IM|Israel IL|Italy IT|Jamaica JM|Japan JP|Jersey JE|Jordan JO|Kazakhstan KZ|Kenya KE|Kiribati KI|Kosovo XK|Kuwait KW|Kyrgyzstan KG|Laos LA|Latvia LV|Lebanon LB|Lesotho LS|Liberia LR|Libya LY|Liechtenstein LI|Lithuania LT|Luxembourg LU|Macao MO|Madagascar MG|Malawi MW|Malaysia MY|Maldives MV|Mali ML|Malta MT|Marshall Islands MH|Mauritania MR|Mauritius MU|Mexico MX|Micronesia FM|Moldova MD|Monaco MC|Mongolia MN|Montenegro ME|Morocco MA|Mozambique MZ|Myanmar MM|Namibia NA|Nauru NR|Nepal NP|Netherlands NL|New Zealand NZ|Nicaragua NI|Niger NE|Nigeria NG|North Korea KP|North Macedonia MK|Northern Ireland GB-NIR|Norway NO|Oman OM|Pakistan PK|Palau PW|Palestine PS|Panama PA|Papua New Guinea PG|Paraguay PY|Peru PE|Philippines PH|Poland PL|Portugal PT|Puerto Rico PR|Qatar QA|Romania RO|Russia RU|Rwanda RW|Saint Kitts and Nevis KN|Saint Lucia LC|Saint Vincent and the Grenadines VC|Samoa WS|San Marino SM|Sao Tome and Principe ST|Saudi Arabia SA|Scotland GB-SCT|Senegal SN|Serbia RS|Seychelles SC|Sierra Leone SL|Singapore SG|Slovakia SK|Slovenia SI|Solomon Islands SB|Somalia SO|South Africa ZA|South Korea KR|South Sudan SS|Spain ES|Sri Lanka LK|Sudan SD|Suriname SR|Sweden SE|Switzerland CH|Syria SY|Taiwan TW|Tajikistan TJ|Tanzania TZ|Thailand TH|Timor-Leste TL|Togo TG|Tonga TO|Trinidad and Tobago TT|Tunisia TN|Türkiye TR|Turkmenistan TM|Tuvalu TV|Uganda UG|Ukraine UA|United Arab Emirates AE|United Kingdom GB|United States US|Uruguay UY|Uzbekistan UZ|Vanuatu VU|Vatican City VA|Venezuela VE|Vietnam VN|Wales GB-WLS|Yemen YE|Zambia ZM|Zimbabwe ZW';
    $list = [];
    foreach (explode('|', $raw) as $e) { $p = strrpos($e, ' '); $list[substr($e, 0, $p)] = substr($e, $p + 1); }
    return $list;
}

/** Places that are wider than one country. */
function country_scopes(): array { return ['Europe' => '🇪🇺', 'Global' => '🌍']; }

function country_is_valid(string $c): bool { return isset(country_list()[$c]) || isset(country_scopes()[$c]); }

function country_flag_for(string $name): string {
    $scopes = country_scopes();
    if (isset($scopes[$name])) return $scopes[$name];
    $code = country_list()[$name] ?? '';
    if ($code === '') return '🌐';
    if (strpos($code, 'GB-') === 0) {   // England, Scotland, Wales: a black flag followed by tag letters
        $tag = strtolower(str_replace('-', '', $code)); $out = "\u{1F3F4}";
        if ($code === 'GB-NIR') return "\u{1F1EC}\u{1F1E7}"; // Northern Ireland has no flag of its own: use the UK one
        foreach (str_split(strtolower('gb' . substr($code, 3))) as $ch) $out .= mb_chr(0xE0000 + ord($ch), 'UTF-8');
        return $out . "\u{E007F}";
    }
    $out = '';
    foreach (str_split($code) as $ch) $out .= mb_chr(0x1F1E6 + ord($ch) - 65, 'UTF-8');
    return $out;
}

/** The picklist: every country, then the wider places. $current is kept as an option if it is not on the list, so saving never loses it. */
function country_options(string $current): string {
    $o = '<option value="">Select country…</option>';
    $inList = country_is_valid($current);
    if ($current !== '' && !$inList) $o .= '<option value="' . h($current) . '" selected>' . h($current) . ' (not on the list: please choose)</option>';
    foreach (array_keys(country_list()) as $c) $o .= '<option value="' . h($c) . '"' . ($c === $current ? ' selected' : '') . '>' . h($c) . '</option>';
    $o .= '<optgroup label="Wider than one country">';
    foreach (array_keys(country_scopes()) as $c) $o .= '<option value="' . h($c) . '"' . ($c === $current ? ' selected' : '') . '>' . h($c) . '</option>';
    return $o . '</optgroup>';
}
