<?php
defined('ABSPATH') || exit;

/** Plain-text prompts and accessible names for the two listening games. */
function ll_tools_listening_engine_labels(): array {
    if (explode('_', ll_tools_current_entity_translation_locale())[0] === 'tr') {
        return [
            'marketMissing' => 'Oynamak için en az dört sesli ürün resmi gerekiyor.',
            'marketReplay' => 'Siparişin tamamını tekrar dinle',
            'marketHint' => 'Sıradaki ürün için ipucu al',
            'marketOrder' => 'Sipariş',
            'marketCounter' => 'Tezgâh',
            'marketPacked' => '%1$d. %2$s eklendi. Tekrar dinle.',
            'marketCustomer' => '%1$d. müşteri',
            'marketListenItem' => '%1$d. ürünü dinle',
            'marketOneItem' => '%1$d. müşteri. Bir ürün. Duyduğun ürünü seç.',
            'marketManyItems' => '%1$d. müşteri. %2$d ürün. Duyduğun sırayla seç.',
            'marketCompleted' => '%1$d. sipariş tamamlandı',
            'marketListenNext' => 'Sıradaki ürünü dinle.',
            'marketCorrect' => 'Doğru. %1$s',
            'marketTryAgain' => 'Tekrar dene.',
            'flightValley' => 'Çam Vadisi',
            'flightCanyon' => 'Kızıl Kanyon',
            'flightPass' => 'Kar Geçidi',
            'flightMissing' => 'Oynamak için ses kaydı olan en az üç resim veya renk gerekiyor.',
            'flightChoosePicture' => 'Duyduğun kelimenin resmini seç',
            'flightChooseColor' => 'Duyduğun renkteki halkayı seç',
            'flightLetters' => 'Aa',
            'flightShowWords' => 'Türkçe kelimeleri göster',
            'flightShowColors' => 'Türkçe renk adlarını göster',
            'flightRetry' => 'Tekrar dinle.',
            'flightStars' => '%1$s · %2$d / %3$d yıldız',
        ];
    }

    return [
        'marketMissing' => __('You need at least four items with pictures and audio to play.', 'll-tools-text-domain'),
        'marketReplay' => __('Listen to the whole order again', 'll-tools-text-domain'),
        'marketHint' => __('Get a hint for the next item', 'll-tools-text-domain'),
        'marketOrder' => __('Order', 'll-tools-text-domain'),
        'marketCounter' => __('Market stall', 'll-tools-text-domain'),
        /* translators: 1: position in the order, 2: name of the item. */
        'marketPacked' => __('%1$d. %2$s added. Listen again.', 'll-tools-text-domain'),
        /* translators: %1$d is the customer number. */
        'marketCustomer' => __('Customer %1$d', 'll-tools-text-domain'),
        /* translators: %1$d is the position of the item in the order. */
        'marketListenItem' => __('Listen to item %1$d', 'll-tools-text-domain'),
        /* translators: %1$d is the customer number. */
        'marketOneItem' => __('Customer %1$d. Choose the item you hear.', 'll-tools-text-domain'),
        /* translators: 1: customer number, 2: number of items in this order. */
        'marketManyItems' => __('Customer %1$d. Choose %2$d items in the order you hear them.', 'll-tools-text-domain'),
        /* translators: %1$d is the number of the completed order. */
        'marketCompleted' => __('Order %1$d complete', 'll-tools-text-domain'),
        'marketListenNext' => __('Listen for the next item.', 'll-tools-text-domain'),
        /* translators: %1$s is the word and its translation. */
        'marketCorrect' => __('Correct. %1$s', 'll-tools-text-domain'),
        'marketTryAgain' => __('Try again.', 'll-tools-text-domain'),
        'flightValley' => __('Pine Valley', 'll-tools-text-domain'),
        'flightCanyon' => __('Red Canyon', 'll-tools-text-domain'),
        'flightPass' => __('Snow Pass', 'll-tools-text-domain'),
        'flightMissing' => __('You need at least three pictures or colors with audio to play.', 'll-tools-text-domain'),
        'flightChoosePicture' => __('Choose the picture that matches the word you hear', 'll-tools-text-domain'),
        'flightChooseColor' => __('Choose the ring that matches the color you hear', 'll-tools-text-domain'),
        /* translators: A short symbol on the button that toggles written labels. */
        'flightLetters' => __('Aa', 'll-tools-text-domain'),
        'flightShowWords' => __('Show word labels', 'll-tools-text-domain'),
        'flightShowColors' => __('Show color names', 'll-tools-text-domain'),
        'flightRetry' => __('Listen again.', 'll-tools-text-domain'),
        /* translators: 1: flight route, 2: stars collected, 3: stars available. */
        'flightStars' => __('%1$s · %2$d of %3$d stars', 'll-tools-text-domain'),
    ];
}
