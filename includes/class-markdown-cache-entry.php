<?php
/**
 * Markdown Cache Entry class.
 *
 * @package AI_Markdown_Generator
 */

namespace AI_Markdown_Generator;

defined( 'ABSPATH' ) || exit;

/**
 * Class Markdown_Cache_Entry
 *
 * Value object representing a cached Markdown response.
 */
class Markdown_Cache_Entry {

	/**
	 * Markdown body content.
	 *
	 * @var string
	 */
	private $markdown;

	/**
	 * Canonical URL of the content.
	 *
	 * @var string
	 */
	private $canonical_url;

	/**
	 * Content type header.
	 *
	 * @var string
	 */
	private $content_type;

	/**
	 * Robots header value.
	 *
	 * @var string
	 */
	private $robots_header;

	/**
	 * Timestamp when cache was created.
	 *
	 * @var int
	 */
	private $created_time;

	/**
	 * Last modified timestamp of the subject.
	 *
	 * @var int
	 */
	private $modified_time;

	/**
	 * Strong ETag hash.
	 *
	 * @var string
	 */
	private $etag;

	/**
	 * Cache schema version.
	 *
	 * @var int
	 */
	private $schema_version;

	/**
	 * Additional metadata context.
	 *
	 * @var array
	 */
	private $extra_metadata;

	/**
	 * Constructor.
	 *
	 * @param string $markdown       Markdown body.
	 * @param string $canonical_url  Canonical URL.
	 * @param string $content_type   Content-Type value.
	 * @param string $robots_header  Robots header value.
	 * @param int    $created_time   Creation timestamp.
	 * @param int    $modified_time  Modification timestamp.
	 * @param string $etag           ETag.
	 * @param int    $schema_version Cache schema version.
	 * @param array  $extra_metadata Extra metadata.
	 */
	public function __construct(
		$markdown,
		$canonical_url,
		$content_type = 'text/markdown; charset=UTF-8',
		$robots_header = '',
		$created_time = 0,
		$modified_time = 0,
		$etag = '',
		$schema_version = 1,
		array $extra_metadata = array()
	) {
		$this->markdown       = (string) $markdown;
		$this->canonical_url  = (string) $canonical_url;
		$this->content_type   = (string) $content_type;
		$this->robots_header  = (string) $robots_header;
		$this->created_time   = (int) $created_time;
		$this->modified_time  = (int) $modified_time;
		$this->etag           = (string) $etag;
		$this->schema_version = (int) $schema_version;
		$this->extra_metadata = $extra_metadata;
	}

	/**
	 * Get Markdown content.
	 *
	 * @return string
	 */
	public function get_markdown() {
		return $this->markdown;
	}

	/**
	 * Get Canonical URL.
	 *
	 * @return string
	 */
	public function get_canonical_url() {
		return $this->canonical_url;
	}

	/**
	 * Get Content Type.
	 *
	 * @return string
	 */
	public function get_content_type() {
		return $this->content_type;
	}

	/**
	 * Get Robots Header.
	 *
	 * @return string
	 */
	public function get_robots_header() {
		return $this->robots_header;
	}

	/**
	 * Get Created Time.
	 *
	 * @return int
	 */
	public function get_created_time() {
		return $this->created_time;
	}

	/**
	 * Get Modified Time.
	 *
	 * @return int
	 */
	public function get_modified_time() {
		return $this->modified_time;
	}

	/**
	 * Get ETag.
	 *
	 * @return string
	 */
	public function get_etag() {
		return $this->etag;
	}

	/**
	 * Get Schema Version.
	 *
	 * @return int
	 */
	public function get_schema_version() {
		return $this->schema_version;
	}

	/**
	 * Get Extra Metadata.
	 *
	 * @return array
	 */
	public function get_extra_metadata() {
		return $this->extra_metadata;
	}
}
