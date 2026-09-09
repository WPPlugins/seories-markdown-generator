<?php
/**
 * AI Bot Registry service.
 *
 * @package AI_Markdown_Generator
 */

namespace AI_Markdown_Generator;

defined( 'ABSPATH' ) || exit;

/**
 * Class AI_Bot_Registry
 *
 * Central registry of recognized AI crawler bots and user agents.
 * Categorizes bots by primary purpose (search/user-request vs training)
 * and provides safe token boundary matching.
 */
class AI_Bot_Registry {

	/**
	 * Category identifier for search and user-directed bots.
	 *
	 * @var string
	 */
	const CATEGORY_SEARCH_USER = 'search_user';

	/**
	 * Category identifier for model training and dataset gathering bots.
	 *
	 * @var string
	 */
	const CATEGORY_TRAINING = 'training';

	/**
	 * Default registry of AI bots.
	 *
	 * @var array<string, array<string, string>>
	 */
	protected $default_bots = array(
		// OpenAI search and user-directed bots.
		'oai_searchbot'    => array(
			'id'          => 'oai_searchbot',
			'token'       => 'OAI-SearchBot',
			'name'        => 'OAI-SearchBot',
			'vendor'      => 'OpenAI',
			'category'    => self::CATEGORY_SEARCH_USER,
			'description' => 'Search indexing bot used to discover and display websites in ChatGPT search results.',
		),
		'chatgpt_user'     => array(
			'id'          => 'chatgpt_user',
			'token'       => 'ChatGPT-User',
			'name'        => 'ChatGPT-User',
			'vendor'      => 'OpenAI',
			'category'    => self::CATEGORY_SEARCH_USER,
			'description' => 'User-directed client visiting web pages upon prompt in ChatGPT.',
		),

		// Anthropic search and user-directed bots.
		'claude_searchbot' => array(
			'id'          => 'claude_searchbot',
			'token'       => 'Claude-SearchBot',
			'name'        => 'Claude-SearchBot',
			'vendor'      => 'Anthropic',
			'category'    => self::CATEGORY_SEARCH_USER,
			'description' => 'Search indexing bot used to improve Claude search answer quality.',
		),
		'claude_user'      => array(
			'id'          => 'claude_user',
			'token'       => 'Claude-User',
			'name'        => 'Claude-User',
			'vendor'      => 'Anthropic',
			'category'    => self::CATEGORY_SEARCH_USER,
			'description' => 'User-directed client fetching web page content upon Claude user request.',
		),

		// Perplexity search and user-directed bots.
		'perplexitybot'    => array(
			'id'          => 'perplexitybot',
			'token'       => 'PerplexityBot',
			'name'        => 'PerplexityBot',
			'vendor'      => 'Perplexity',
			'category'    => self::CATEGORY_SEARCH_USER,
			'description' => 'Search indexer bot used by Perplexity to find and cite web pages.',
		),
		'perplexity_user'  => array(
			'id'          => 'perplexity_user',
			'token'       => 'Perplexity-User',
			'name'        => 'Perplexity-User',
			'vendor'      => 'Perplexity',
			'category'    => self::CATEGORY_SEARCH_USER,
			'description' => 'User-directed client fetching page content upon Perplexity user request.',
		),

		// Training and foundation model dataset crawlers.
		'gptbot'           => array(
			'id'          => 'gptbot',
			'token'       => 'GPTBot',
			'name'        => 'GPTBot',
			'vendor'      => 'OpenAI',
			'category'    => self::CATEGORY_TRAINING,
			'description' => 'Web crawler gathering training datasets for OpenAI AI models.',
		),
		'claudebot'        => array(
			'id'          => 'claudebot',
			'token'       => 'ClaudeBot',
			'name'        => 'ClaudeBot',
			'vendor'      => 'Anthropic',
			'category'    => self::CATEGORY_TRAINING,
			'description' => 'Web crawler gathering training datasets for Anthropic AI models.',
		),
	);

	/**
	 * Get all registered bots.
	 *
	 * Applies the 'ai_markdown_generator_ai_bot_registry' filter.
	 *
	 * @return array<string, array<string, string>>
	 */
	public function get_all_bots() {
		$bots = array(
			// OpenAI search and user-directed bots.
			'oai_searchbot'    => array(
				'id'          => 'oai_searchbot',
				'token'       => 'OAI-SearchBot',
				'name'        => 'OAI-SearchBot',
				'vendor'      => 'OpenAI',
				'category'    => self::CATEGORY_SEARCH_USER,
				'description' => __( 'Search indexing bot used to discover and display websites in ChatGPT search results.', 'seories-markdown-generator' ),
			),
			'chatgpt_user'     => array(
				'id'          => 'chatgpt_user',
				'token'       => 'ChatGPT-User',
				'name'        => 'ChatGPT-User',
				'vendor'      => 'OpenAI',
				'category'    => self::CATEGORY_SEARCH_USER,
				'description' => __( 'User-directed client visiting web pages upon prompt in ChatGPT.', 'seories-markdown-generator' ),
			),

			// Anthropic search and user-directed bots.
			'claude_searchbot' => array(
				'id'          => 'claude_searchbot',
				'token'       => 'Claude-SearchBot',
				'name'        => 'Claude-SearchBot',
				'vendor'      => 'Anthropic',
				'category'    => self::CATEGORY_SEARCH_USER,
				'description' => __( 'Search indexing bot used to improve Claude search answer quality.', 'seories-markdown-generator' ),
			),
			'claude_user'      => array(
				'id'          => 'claude_user',
				'token'       => 'Claude-User',
				'name'        => 'Claude-User',
				'vendor'      => 'Anthropic',
				'category'    => self::CATEGORY_SEARCH_USER,
				'description' => __( 'User-directed client fetching web page content upon Claude user request.', 'seories-markdown-generator' ),
			),

			// Perplexity search and user-directed bots.
			'perplexitybot'    => array(
				'id'          => 'perplexitybot',
				'token'       => 'PerplexityBot',
				'name'        => 'PerplexityBot',
				'vendor'      => 'Perplexity',
				'category'    => self::CATEGORY_SEARCH_USER,
				'description' => __( 'Search indexer bot used by Perplexity to find and cite web pages.', 'seories-markdown-generator' ),
			),
			'perplexity_user'  => array(
				'id'          => 'perplexity_user',
				'token'       => 'Perplexity-User',
				'name'        => 'Perplexity-User',
				'vendor'      => 'Perplexity',
				'category'    => self::CATEGORY_SEARCH_USER,
				'description' => __( 'User-directed client fetching page content upon Perplexity user request.', 'seories-markdown-generator' ),
			),

			// Training and foundation model dataset crawlers.
			'gptbot'           => array(
				'id'          => 'gptbot',
				'token'       => 'GPTBot',
				'name'        => 'GPTBot',
				'vendor'      => 'OpenAI',
				'category'    => self::CATEGORY_TRAINING,
				'description' => __( 'Web crawler gathering training datasets for OpenAI AI models.', 'seories-markdown-generator' ),
			),
			'claudebot'        => array(
				'id'          => 'claudebot',
				'token'       => 'ClaudeBot',
				'name'        => 'ClaudeBot',
				'vendor'      => 'Anthropic',
				'category'    => self::CATEGORY_TRAINING,
				'description' => __( 'Web crawler gathering training datasets for Anthropic AI models.', 'seories-markdown-generator' ),
			),
		);

		if ( function_exists( 'apply_filters' ) ) {
			/**
			 * Filter the list of recognized AI bots.
			 *
			 * @param array $bots Array of bot definitions.
			 */
			$filtered = apply_filters( 'ai_markdown_generator_ai_bot_registry', $bots );
			if ( is_array( $filtered ) ) {
				$valid = array();
				foreach ( $filtered as $key => $bot ) {
					if ( is_array( $bot ) && isset( $bot['id'], $bot['token'], $bot['name'], $bot['category'] ) ) {
						$valid[ (string) $key ] = $bot;
					}
				}
				if ( ! empty( $valid ) ) {
					$bots = $valid;
				}
			}
		}

		return $bots;
	}

	/**
	 * Get bots belonging to a specific category.
	 *
	 * @param string $category Category identifier.
	 * @return array<string, array<string, string>>
	 */
	public function get_bots_by_category( $category ) {
		$all      = $this->get_all_bots();
		$filtered = array();

		foreach ( $all as $id => $bot ) {
			if ( isset( $bot['category'] ) && $bot['category'] === $category ) {
				$filtered[ $id ] = $bot;
			}
		}

		return $filtered;
	}

	/**
	 * Get all valid bot identifier keys (allowlist).
	 *
	 * @return string[]
	 */
	public function get_all_bot_ids() {
		return array_keys( $this->get_all_bots() );
	}

	/**
	 * Check if a bot ID is registered in the registry.
	 *
	 * @param string $bot_id Bot identifier.
	 * @return bool
	 */
	public function is_valid_bot_id( $bot_id ) {
		if ( ! is_string( $bot_id ) || '' === trim( $bot_id ) ) {
			return false;
		}
		return in_array( $bot_id, $this->get_all_bot_ids(), true );
	}

	/**
	 * Get bot definition by ID.
	 *
	 * @param string $bot_id Bot identifier.
	 * @return array<string, string>|null
	 */
	public function get_bot( $bot_id ) {
		$all = $this->get_all_bots();
		return isset( $all[ $bot_id ] ) ? $all[ $bot_id ] : null;
	}

	/**
	 * Match incoming User-Agent against allowed bot IDs.
	 *
	 * Uses strict token boundaries to avoid false positives (e.g. NotGPTBot, FakeClaudeBotTest).
	 *
	 * @param string|null $user_agent      Raw User-Agent string.
	 * @param string[]    $allowed_bot_ids Array of enabled bot IDs.
	 * @return string|null Matched bot ID if matched, null otherwise.
	 */
	public function match_user_agent( $user_agent, array $allowed_bot_ids ) {
		if ( null === $user_agent ) {
			$user_agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		}

		$user_agent = trim( (string) $user_agent );
		if ( '' === $user_agent || empty( $allowed_bot_ids ) ) {
			return null;
		}

		$all_bots = $this->get_all_bots();

		foreach ( $allowed_bot_ids as $bot_id ) {
			if ( ! is_string( $bot_id ) || ! isset( $all_bots[ $bot_id ] ) ) {
				continue;
			}

			$bot   = $all_bots[ $bot_id ];
			$token = isset( $bot['token'] ) ? $bot['token'] : '';
			if ( '' === $token ) {
				continue;
			}

			// Word/Token boundary pattern matching for User-Agent:
			// Ensures token is preceded and followed by non-alphanumeric/non-hyphen characters or start/end of string.
			$pattern = '/(?:^|[^a-zA-Z0-9_-])' . preg_quote( $token, '/' ) . '(?:[^a-zA-Z0-9_-]|$)/i';
			if ( preg_match( $pattern, $user_agent ) ) {
				return $bot_id;
			}
		}

		return null;
	}
}
