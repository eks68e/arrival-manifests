<?php

namespace App\Importing;

/** The ways offices write a nationality. A spelling that is not here is asked, never guessed. */
class Countries
{
    /** ISO code => every known spelling, in small letters. The last four are always: country, person, and both in Arabic. */
    private const SPELLINGS = [
        'IDN' => ['id', 'indonesia', 'indonesian', 'إندونيسيا', 'إندونيسي'],
        'PAK' => ['pk', 'pakistan', 'pakistani', 'باكستان', 'باكستاني'],
        'TUR' => ['tr', 'turkey', 'türkiye', 'turkish', 'تركيا', 'تركي'],
        'MYS' => ['my', 'malaysia', 'malaysian', 'ماليزيا', 'ماليزي'],
        'BGD' => ['bd', 'bangladesh', 'bangladeshi', 'بنغلاديش', 'بنغلاديشي'],
        'IND' => ['india', 'indian', 'الهند', 'هندي'],
        'IRN' => ['ir', 'iran', 'iranian', 'إيران', 'إيراني'],
        'IRQ' => ['iq', 'iraq', 'iraqi', 'العراق', 'عراقي'],
        'EGY' => ['eg', 'egypt', 'egyptian', 'مصر', 'مصري'],
        'NGA' => ['ng', 'nigeria', 'nigerian', 'نيجيريا', 'نيجيري'],
        'DZA' => ['dz', 'algeria', 'algerian', 'الجزائر', 'جزائري'],
        'MAR' => ['ma', 'morocco', 'moroccan', 'المغرب', 'مغربي'],
        'TUN' => ['tn', 'tunisia', 'tunisian', 'تونس', 'تونسي'],
        'LBY' => ['ly', 'libya', 'libyan', 'ليبيا', 'ليبي'],
        'SDN' => ['sd', 'sudan', 'sudanese', 'السودان', 'سوداني'],
        'SOM' => ['so', 'somalia', 'somali', 'الصومال', 'صومالي'],
        'SEN' => ['sn', 'senegal', 'senegalese', 'السنغال', 'سنغالي'],
        'YEM' => ['ye', 'yemen', 'yemeni', 'اليمن', 'يمني'],
        'JOR' => ['jo', 'jordan', 'jordanian', 'الأردن', 'أردني'],
        'SYR' => ['sy', 'syria', 'syrian', 'سوريا', 'سوري'],
        'LBN' => ['lb', 'lebanon', 'lebanese', 'لبنان', 'لبناني'],
        'PSE' => ['ps', 'palestine', 'palestinian', 'فلسطين', 'فلسطيني'],
        'SAU' => ['sa', 'ksa', 'saudi arabia', 'saudi', 'السعودية', 'سعودي'],
        'ARE' => ['ae', 'uae', 'united arab emirates', 'emirati', 'الإمارات', 'إماراتي'],
        'KWT' => ['kw', 'kuwait', 'kuwaiti', 'الكويت', 'كويتي'],
        'BHR' => ['bh', 'bahrain', 'bahraini', 'البحرين', 'بحريني'],
        'QAT' => ['qa', 'qatar', 'qatari', 'قطر', 'قطري'],
        'OMN' => ['om', 'oman', 'omani', 'عمان', 'عماني'],
        'AFG' => ['af', 'afghanistan', 'afghan', 'أفغانستان', 'أفغاني'],
        'UZB' => ['uz', 'uzbekistan', 'uzbek', 'أوزبكستان', 'أوزبكي'],
        'KAZ' => ['kz', 'kazakhstan', 'kazakh', 'كازاخستان', 'كازاخستاني'],
        'SGP' => ['sg', 'singapore', 'singaporean', 'سنغافورة', 'سنغافوري'],
        'THA' => ['th', 'thailand', 'thai', 'تايلاند', 'تايلاندي'],
        'PHL' => ['ph', 'philippines', 'filipino', 'الفلبين', 'فلبيني'],
        'GBR' => ['gb', 'uk', 'united kingdom', 'british', 'بريطانيا', 'بريطاني'],
        'FRA' => ['fr', 'france', 'french', 'فرنسا', 'فرنسي'],
        'DEU' => ['de', 'germany', 'german', 'ألمانيا', 'ألماني'],
        'USA' => ['us', 'united states', 'american', 'أمريكا', 'أمريكي'],
    ];

    /** @return array<string, string> code => the country in the reader's language, sorted for a list to choose from */
    public static function names(): array
    {
        $place = app()->getLocale() === 'ar' ? -2 : -4;
        $names = array_map(fn (array $spellings) => mb_convert_case(array_slice($spellings, $place, 1)[0], MB_CASE_TITLE), self::SPELLINGS);
        asort($names);

        return $names;
    }

    /** The 3-letter code of a spelling, or null when it is not known. */
    public static function code(mixed $value): ?string
    {
        static $codes = [];

        if ($codes === []) {
            foreach (self::SPELLINGS as $code => $spellings) {
                $codes += array_fill_keys([strtolower($code), ...$spellings], $code);
            }
        }

        return $codes[mb_strtolower(Text::tidy($value))] ?? null;
    }
}
