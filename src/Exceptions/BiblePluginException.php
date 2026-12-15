<?php

namespace CodeZone\Bible\Exceptions;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Exception;

/**
 * Class BibleBrainsException
 *
 * Custom exception class for ApiServices application
 */
class BiblePluginException extends \Exception {
    /**
     * Codes for exceptions whose message is written for the reader (no
     * upstream detail, no keys) and may be shown as-is.
     */
    const BIBLE_NOT_FOUND = 4040;
    const BOOK_NOT_IN_BIBLE = 4041;
    // No Bible Brains key is available (e.g. the shared key list can't be reached).
    const SERVICE_UNAVAILABLE = 5030;

    /**
     * Constructs a new exception instance.
     *
     * @param string $message The exception message. Default is an empty string.
     * @param int $code The exception code. Default is 0.
     * @param Exception|null $previous The previous exception used for exception chaining. Default is null.
     *
     * @return void
     */
	public function __construct( $message = "", $code = 0, ?Exception $previous = null ) {
		parent::__construct( $message, $code, $previous );
	}

	/**
	 * Returns the object as a JSON string representation.
	 *
	 * @return string The JSON string representation of the object.
	 */
	public function __toString() {
		return json_encode( $this->toArray() );
	}

	/**
	 * Returns the object as an array representation.
	 *
	 * @return array The array representation of the object.
	 */
	public function __toArray() {
		return $this->toArray();
	}

	/**
	 * Returns the object as an array representation.
	 *
	 * @return array The array representation of the object.
	 */
	public function toArray() {
		return [
			'error' => $this->message,
			'code'  => $this->code
		];
	}

	/**
	 * Returns the object as a JSON string representation.
	 *
	 * @return string The JSON string representation of the object.
	 */
	public function __toJSON() {
		return json_encode( $this->__toArray() );
	}
}
