<?php
/**
 * YayReviews Constants
 *
 * Centralized configuration constants for the plugin.
 *
 * @package YayReviews
 */

defined('ABSPATH') || exit;

/**
 * API namespace
 */
if (!defined('YAYREV_API_NAMESPACE')) {
    define('YAYREV_API_NAMESPACE', 'yayrev/v1');
}

/**
 * Action Scheduler group
 */
if (!defined('YAYREV_AS_GROUP')) {
    define('YAYREV_AS_GROUP', 'yayrev');
}

/**
 * Cache configuration
 */
if (!defined('YAYREV_CACHE_TTL')) {
    define('YAYREV_CACHE_TTL', 3600); // 1 hour
}

if (!defined('YAYREV_ANALYTICS_CACHE_TTL')) {
    define('YAYREV_ANALYTICS_CACHE_TTL', 1800); // 30 minutes
}

/**
 * Rate limiting defaults
 */
if (!defined('YAYREV_RATE_LIMIT_MEDIA_UPLOAD')) {
    define('YAYREV_RATE_LIMIT_MEDIA_UPLOAD', 10); // 10 uploads per window
}

if (!defined('YAYREV_RATE_LIMIT_MEDIA_WINDOW')) {
    define('YAYREV_RATE_LIMIT_MEDIA_WINDOW', 300); // 5 minutes
}

if (!defined('YAYREV_RATE_LIMIT_TRACKING')) {
    define('YAYREV_RATE_LIMIT_TRACKING', 100); // 100 requests per window
}

if (!defined('YAYREV_RATE_LIMIT_TRACKING_WINDOW')) {
    define('YAYREV_RATE_LIMIT_TRACKING_WINDOW', 60); // 1 minute
}

/**
 * Vote rate limiting defaults (Premium)
 */
if (!defined('YAYREV_RATE_LIMIT_VOTE')) {
    define('YAYREV_RATE_LIMIT_VOTE', 30); // 30 votes per window
}

if (!defined('YAYREV_RATE_LIMIT_VOTE_WINDOW')) {
    define('YAYREV_RATE_LIMIT_VOTE_WINDOW', 3600); // 1 hour
}

/**
 * Media upload limits
 */
if (!defined('YAYREV_MAX_IMAGE_SIZE')) {
    define('YAYREV_MAX_IMAGE_SIZE', 5 * 1024 * 1024); // 5MB
}

if (!defined('YAYREV_MAX_VIDEO_SIZE')) {
    define('YAYREV_MAX_VIDEO_SIZE', 50 * 1024 * 1024); // 50MB
}

if (!defined('YAYREV_MAX_FILES_PER_REVIEW')) {
    define('YAYREV_MAX_FILES_PER_REVIEW', 5);
}

/**
 * Import configuration
 */
if (!defined('YAYREV_IMPORT_BATCH_SIZE')) {
    define('YAYREV_IMPORT_BATCH_SIZE', 50);
}

if (!defined('YAYREV_IMPORT_FILE_RETENTION_DAYS')) {
    define('YAYREV_IMPORT_FILE_RETENTION_DAYS', 7);
}

/**
 * Email configuration
 */
if (!defined('YAYREV_EMAIL_BATCH_SIZE')) {
    define('YAYREV_EMAIL_BATCH_SIZE', 20);
}

if (!defined('YAYREV_EMAIL_MAX_RETRIES')) {
    define('YAYREV_EMAIL_MAX_RETRIES', 3);
}

if (!defined('YAYREV_EMAIL_RETRY_DELAY')) {
    define('YAYREV_EMAIL_RETRY_DELAY', 3600); // 1 hour
}

/**
 * Tracking pixel anonymization
 */
if (!defined('YAYREV_TRACKING_ANONYMIZE_AFTER_DAYS')) {
    define('YAYREV_TRACKING_ANONYMIZE_AFTER_DAYS', 90);
}

/**
 * Reward configuration
 */
if (!defined('YAYREV_COUPON_PREFIX')) {
    define('YAYREV_COUPON_PREFIX', 'YAYREV');
}

if (!defined('YAYREV_COUPON_DEFAULT_EXPIRY_DAYS')) {
    define('YAYREV_COUPON_DEFAULT_EXPIRY_DAYS', 30);
}

/**
 * Review form defaults
 */
if (!defined('YAYREV_DEFAULT_TITLE_MAX_LENGTH')) {
    define('YAYREV_DEFAULT_TITLE_MAX_LENGTH', 100);
}

if (!defined('YAYREV_DEFAULT_REVIEW_MIN_LENGTH')) {
    define('YAYREV_DEFAULT_REVIEW_MIN_LENGTH', 0);
}

if (!defined('YAYREV_DEFAULT_REVIEW_MAX_LENGTH')) {
    define('YAYREV_DEFAULT_REVIEW_MAX_LENGTH', 0); // 0 = unlimited
}

/**
 * Trust proxy headers (X-Forwarded-For, CF-Connecting-IP) for client IP detection.
 * Enable only if site is behind a trusted reverse proxy or Cloudflare.
 */
if (!defined('YAYREV_TRUST_PROXY_HEADERS')) {
    define('YAYREV_TRUST_PROXY_HEADERS', false);
}

/**
 * Debug mode
 */
if (!defined('YAYREV_DEBUG')) {
    define('YAYREV_DEBUG', defined('WP_DEBUG') && WP_DEBUG);
}

/**
 * AI Summary configuration
 */
if (!defined('YAYREV_TABLE_SUMMARIES')) {
    define('YAYREV_TABLE_SUMMARIES', 'yayrev_review_summaries');
}

if (!defined('YAYREV_PROXY_API_URL')) {
    define('YAYREV_PROXY_API_URL', 'https://ai-server.instawp.co/wp-json/yayrev-proxy/v1');
}

if (!defined('YAYREV_PROXY_TIMEOUT')) {
    define('YAYREV_PROXY_TIMEOUT', 45);
}

if (!defined('YAYREV_GEMINI_API_URL')) {
    define('YAYREV_GEMINI_API_URL', 'https://generativelanguage.googleapis.com/v1beta/models');
}

if (!defined('YAYREV_GEMINI_MODEL')) {
    define('YAYREV_GEMINI_MODEL', 'gemini-2.5-flash');
}

if (!defined('YAYREV_GEMINI_TIMEOUT')) {
    define('YAYREV_GEMINI_TIMEOUT', 30);
}

/**
 * Store Reviews configuration (Premium)
 */
if (!defined('YAYREV_STORE_REVIEW_CRITERIA_MAX')) {
    define('YAYREV_STORE_REVIEW_CRITERIA_MAX', 5);
}

if (!defined('YAYREV_STORE_REVIEW_TITLE_MAX_LENGTH')) {
    define('YAYREV_STORE_REVIEW_TITLE_MAX_LENGTH', 255);
}

if (!defined('YAYREV_STORE_REVIEW_CACHE_TTL')) {
    define('YAYREV_STORE_REVIEW_CACHE_TTL', 3600); // 1 hour
}

if (!defined('YAYREV_STORE_REVIEW_TABLE')) {
    define('YAYREV_STORE_REVIEW_TABLE', 'yayrev_store_reviews');
}

if (!defined('YAYREV_STORE_REVIEW_MEDIA_TABLE')) {
    define('YAYREV_STORE_REVIEW_MEDIA_TABLE', 'yayrev_store_review_media');
}

if (!defined('YAYREV_STORE_REVIEW_META_TABLE')) {
    define('YAYREV_STORE_REVIEW_META_TABLE', 'yayrev_store_review_meta');
}

if (!defined('YAYREV_STORE_REVIEW_REPLIES_TABLE')) {
    define('YAYREV_STORE_REVIEW_REPLIES_TABLE', 'yayrev_store_review_replies');
}

/**
 * Review votes table (Premium)
 */
if (!defined('YAYREV_REVIEW_VOTES_TABLE')) {
    define('YAYREV_REVIEW_VOTES_TABLE', 'yayrev_review_votes');
}

/**
 * Store review votes table (Premium)
 */
if (!defined('YAYREV_STORE_REVIEW_VOTES_TABLE')) {
    define('YAYREV_STORE_REVIEW_VOTES_TABLE', 'yayrev_store_review_votes');
}

/**
 * Q&A votes table (Premium)
 */
if (!defined('YAYREV_QNA_VOTES_TABLE')) {
    define('YAYREV_QNA_VOTES_TABLE', 'yayrev_qna_votes');
}

 /**
 * Nuggets table (Premium)
 */
if (!defined('YAYREV_NUGGETS_TABLE')) {
    define('YAYREV_NUGGETS_TABLE', 'yayrev_nuggets');
}
