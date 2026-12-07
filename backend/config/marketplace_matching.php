<?php

/**
 * Marketplace two-way matching configuration.
 *
 * Every weight, threshold and lexicon used by the recommendation engine lives
 * here so behaviour can be tuned without touching service classes.
 *
 * The engine is read-only: it never creates requests, offers or reservations.
 */
return [

    /*
    |--------------------------------------------------------------------------
    | Scoring weights
    |--------------------------------------------------------------------------
    |
    | Title is the primary signal. Category acts as a gate AND a booster.
    | Description may only support an existing title match; it can never create
    | one on its own. Weights are percentages and must sum to 100.
    |
    */
    'weights' => [
        'title' => 50,
        'category' => 30,
        'description' => 20,
    ],

    /*
    |--------------------------------------------------------------------------
    | Score bands (0-100)
    |--------------------------------------------------------------------------
    |
    | Below "good" the pair is excluded from recommendations entirely.
    |
    */
    'thresholds' => [
        'strong' => 80,
        'good' => 60,
    ],

    /*
    |--------------------------------------------------------------------------
    | Title evidence scores
    |--------------------------------------------------------------------------
    |
    | Each title-evidence signal yields a 0..1 score. They are combined with
    | max() so the same evidence is never counted twice.
    |
    */
    'title_evidence' => [
        'exact' => 1.0,
        'phrase' => 0.95,
        'head_noun' => 0.90,
        'generic_head_absorbed' => 0.85,
        'containment_head_aligned_single_prefix' => 0.90,
        'containment_head_aligned_multi_prefix' => 0.80,
    ],

    /*
    |--------------------------------------------------------------------------
    | Incompatibility penalties
    |--------------------------------------------------------------------------
    |
    | Applied multiplicatively to title evidence before the weighted sum.
    | These describe physical incompatibility, not mere lexical difference.
    |
    */
    'penalties' => [
        // "laptop" vs "laptop charger": an accessory is not a substitute.
        'accessory_mismatch' => 0.30,

        // "iphone 17" vs "iphone 16": same family, different model.
        'model_mismatch' => 0.30,

        // "programming handbook" vs "networking handbook": same generic head
        // noun, disjoint topical qualifiers.
        'qualifier_divergence' => 0.45,
    ],

    /*
    |--------------------------------------------------------------------------
    | Relevance gates
    |--------------------------------------------------------------------------
    */
    'gates' => [
        // Minimum title evidence for a pair to be recommendable at all.
        'min_title_score' => 0.05,

        // Description is only folded into the weighted sum when title evidence
        // reaches this level; below it, description is ignored entirely.
        'description_requires_title' => 0.60,

        // Matching categories are mandatory for this MVP.
        'require_same_category' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Candidate retrieval
    |--------------------------------------------------------------------------
    |
    | Candidates are filtered and ordered in SQL BEFORE this limit is applied.
    | A bounded window may miss very old eligible listings; this is documented
    | and intentional to keep every request cost bounded.
    |
    */
    'candidate_limit' => 300,

    /*
    |--------------------------------------------------------------------------
    | Result limits
    |--------------------------------------------------------------------------
    |
    | Limits are applied per source listing so one source cannot consume every
    | recommendation slot.
    |
    */
    'result_limit' => 12,
    'min_result_limit' => 1,
    'max_result_limit' => 50,

    'ai' => [
        'enabled' => (bool) env('MARKETPLACE_AI_ENABLED', false),
        'url' => env('MATCHING_AI_URL', 'http://127.0.0.1:8001'),
        'token' => env('MATCHING_AI_TOKEN', ''),
        'timeout' => (float) env('MATCHING_AI_TIMEOUT', 3),
        'connect_timeout' => (float) env('MATCHING_AI_CONNECT_TIMEOUT', 0.25),
        'budget' => (float) env('MATCHING_AI_BUDGET', 3),
        'batch_size' => (int) env('MATCHING_AI_BATCH_SIZE', 32),
        'max_titles' => (int) env('MATCHING_AI_MAX_TITLES', 512),
        'cache_seconds' => (int) env('MATCHING_AI_CACHE_SECONDS', 86400),
        'cooldown_seconds' => (int) env('MATCHING_AI_COOLDOWN_SECONDS', 5),
        'threshold' => (float) env('MARKETPLACE_AI_THRESHOLD', 0.71),
        'borderline_margin' => (float) env('MARKETPLACE_AI_BORDERLINE_MARGIN', 0.04),
        'identity' => [
            'model' => env('MATCHING_AI_MODEL', 'sentence-transformers/paraphrase-multilingual-MiniLM-L12-v2'),
            'revision' => env('MATCHING_AI_REVISION', 'e8f8c211226b894fcb81acc59f3b34ba3efd5f42'),
            'runtime' => env('MATCHING_AI_RUNTIME', 'onnxruntime-cpu'),
            'runtime_version' => env('MATCHING_AI_RUNTIME_VERSION', '1.24.4'),
            'artifact_version' => env('MATCHING_AI_ARTIFACT', 'onnx/model_quint8_avx2.onnx@sha256:98a01d88b7de996cdea58c32ca71208c09968d143798814b2ea09d3439dc334f;layout=int8-singleton-v1'),
            'input_format' => 'title-v1',
            'dimensions' => 384,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Lexicons
    |--------------------------------------------------------------------------
    |
    | These are curated word lists, not semantic understanding. They are kept in
    | configuration so they can be extended without code changes.
    |
    */

    // English stop-words removed during normalization. Model numbers and
    // product attributes are deliberately NOT included.
    'stop_words' => [
        'a', 'an', 'the', 'for', 'and', 'or', 'of', 'to', 'in', 'on', 'with',
        'is', 'are', 'my', 'me', 'it', 'this', 'that', 'new', 'used', 'good',
        'condition', 'sale', 'sell', 'selling', 'free', 'giveaway', 'want',
        'wanted', 'need', 'needed', 'looking', 'please', 'original', 'genuine',
        'authentic',
    ],

    // Words that name an accessory or a part rather than the product itself.
    // Burmese equivalents are included so accessory detection is script-consistent
    // (အိတ် = bag, ကာဗာ = cover, ကြိုး = cable/cord, ဘောင် = frame).
    'accessory_terms' => [
        'case', 'cover', 'charger', 'cable', 'bag', 'sleeve', 'protector',
        'stand', 'pouch', 'holder', 'adapter', 'keyboard', 'mouse', 'strap',
        'shell', 'skin', 'tempered', 'glass', 'film', 'dock', 'hub',
        'အိတ်', 'ကာဗာ', 'ကြိုး', 'ဘောင်',
    ],

    // Generic category nouns. Sharing ONLY one of these is not evidence of a
    // real match ("programming handbook" vs "networking handbook").
    // Burmese equivalents are included for the same reason.
    'generic_nouns' => [
        'book', 'books', 'handbook', 'textbook', 'notebook', 'calculator',
        'chair', 'table', 'desk', 'laptop', 'phone', 'mobile', 'bag', 'watch',
        'pen', 'pencil', 'paper', 'bottle', 'cup', 'fan', 'lamp', 'monitor',
        'charger', 'cable', 'boiler',
        'စာအုပ်', 'အိတ်', 'ဖုန်း', 'မျက်မှန်', 'နာရီ', 'ကုတ်အင်္ကျီ', 'ဖိနပ်', 'ဘောပင်',
    ],

    // Known brand / family tokens used to recognise "brand + generic noun".
    'brand_tokens' => [
        'dell', 'hp', 'lenovo', 'apple', 'samsung', 'xiaomi', 'asus', 'acer',
        'canon', 'epson', 'brother', 'logitech', 'intel', 'amd', 'nvidia',
        'sandisk', 'casio', 'sony', 'thinkpad', 'inspiron', 'macbook',
    ],

    /*
    |--------------------------------------------------------------------------
    | Unicode
    |--------------------------------------------------------------------------
    |
    | Myanmar script ranges preserved during normalization. Burmese text has no
    | word spaces, so character trigrams are used as a best-effort fallback.
    |
    */
    'myanmar_ranges' => '\x{1000}-\x{109F}\x{AA60}-\x{AA7F}\x{A9E0}-\x{A9FF}',

];
