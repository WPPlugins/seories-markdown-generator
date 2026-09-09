<?php
/**
 * Markdown Cache Store class.
 *
 * @package AI_Markdown_Generator
 */

namespace AI_Markdown_Generator;

defined( 'ABSPATH' ) || exit;

/**
 * Class Markdown_Cache_Store
 *
 * Abstracted storage backend. Integrates with WordPress Object Cache API or fallback Transients API.
 */
class Markdown_Cache_Store {

	/**
	 * Cache group name.
	 *
	 * @var string
	 */
	const CACHE_GROUP = 'ai_markdown_generator';

	/**
	 * Retrieve cache entry.
	 *
	 * @param string $key Hashed key.
	 * @return Markdown_Cache_Entry|null Retrieved cache entry or null.
	 */
	public function get( $key ) {
		$store_key = $this->get_store_key( $key );

		if ( $this->use_object_cache() ) {
			$value = wp_cache_get( $store_key, self::CACHE_GROUP );
			return $value instanceof Markdown_Cache_Entry ? $value : null;
		}

		$value = get_transient( $store_key );
		return $value instanceof Markdown_Cache_Entry ? $value : null;
	}

	/**
	 * Write cache entry.
	 *
	 * @param string               $key   Hashed key.
	 * @param Markdown_Cache_Entry $entry Cache entry.
	 * @param int                  $ttl   Time to live in seconds.
	 * @return bool True on success, false on failure.
	 */
	public function set( $key, Markdown_Cache_Entry $entry, $ttl ) {
		$store_key = $this->get_store_key( $key );

		if ( $this->use_object_cache() ) {
			return (bool) wp_cache_set( $store_key, $entry, self::CACHE_GROUP, $ttl );
		}

		return (bool) set_transient( $store_key, $entry, $ttl );
	}

	/**
	 * Delete cache entry.
	 *
	 * @param string $key Hashed key.
	 * @return bool True on success, false on failure.
	 */
	public function delete( $key ) {
		$store_key = $this->get_store_key( $key );

		if ( $this->use_object_cache() ) {
			return (bool) wp_cache_delete( $store_key, self::CACHE_GROUP );
		}

		return (bool) delete_transient( $store_key );
	}

	/**
	 * Attempt to acquire stampede lock.
	 *
	 * @param string $key Hashed key.
	 * @param int    $ttl Time to live for lock in seconds.
	 * @return bool True if lock acquired, false otherwise.
	 */
	public function acquire_lock( $key, $ttl = 15 ) {
		$lock_key = $this->get_lock_key( $key );

		if ( $this->use_object_cache() ) {
			// wp_cache_add is atomic on external object cache backends.
			return (bool) wp_cache_add( $lock_key, 1, self::CACHE_GROUP, $ttl );
		}

		// Fallback transient lock checks (best effort transients check).
		if ( false !== get_transient( $lock_key ) ) {
			return false;
		}

		return (bool) set_transient( $lock_key, 1, $ttl );
	}

	/**
	 * Release stampede lock.
	 *
	 * @param string $key Hashed key.
	 * @return bool True on success, false on failure.
	 */
	public function release_lock( $key ) {
		$lock_key = $this->get_lock_key( $key );

		if ( $this->use_object_cache() ) {
			return (bool) wp_cache_delete( $lock_key, self::CACHE_GROUP );
		}

		return (bool) delete_transient( $lock_key );
	}

	/**
	 * Check if external object cache should be used.
	 *
	 * @return bool True if ext object cache is available.
	 */
	public function use_object_cache() {
		return function_exists( 'wp_using_ext_object_cache' ) && wp_using_ext_object_cache();
	}

	/**
	 * Format key for transient/cache.
	 *
	 * @param string $key Hash.
	 * @return string Prefix + key.
	 */
	protected function get_store_key( $key ) {
		return 'ai_md_c_' . $key;
	}

	/**
	 * Format lock key.
	 *
	 * @param string $key Hash.
	 * @return string Lock key.
	 */
	protected function get_lock_key( $key ) {
		return 'ai_md_lock_' . $key;
	}
}
