<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace Genesis\Component\Response;

/**
 * Class JsonResponse
 * @package Genesis\Component\Response
 */
class JsonResponse extends Response
{
    /** @var string */
    public string $mimeType = 'application/json';

    /** @var bool */
    protected bool $success = true;
    /** @var string */
    protected string $message = '';
    /** @var array */
    protected array $exceptions = [];
    /** @var array */
    protected array $messages = [];
    /** @var array */
    protected mixed $content = [];

    /**
     * JsonResponse constructor.
     * @param string|array|Response|\Exception $content
     * @param int $status
     */
    public function __construct(mixed $content = '', int $status = 200)
    {
        parent::__construct($content, $status);
    }

    /**
     * @param string|array $content
     * @param bool $success
     * @return $this
     */
    public function setContent(mixed $content, bool $success = true): static
    {
        $this->success = (bool) $success;

        if (is_array($content)) {
            foreach ($content as $key => $value) {
                $this->parseValue($key, $value);
            }
        } else {
            $this->parseValue(null, $content);
        }

        return $this;
    }

    /**
     * @return string
     */
    public function __toString(): string
    {
        // Empty output buffer to make sure that the response is clean and valid.
        while (($output = ob_get_clean()) !== false) {
            // In debug mode send also output buffers (debug dumps, PHP notices and warnings).
            if ($output && (GENESIS_DEBUG || headers_sent())) {
                $this->messages['php'][] = $output;
            }
        }

        $json = [
            'code' => $this->code,
            'success' => $this->success
        ];
        if ($this->messages) {
            $json['messages'] = $this->messages;
        }
        if ($this->exceptions) {
            $json['exceptions'] = $this->exceptions;
        }
        if (GENESIS_DEBUG) {
            $json['memory'] = ['peak' => memory_get_peak_usage(), 'current' => memory_get_usage()];
        }
        $json += $this->content;

        return (string) json_encode($json);
    }

    /**
     * @param int|string|null $key
     * @param mixed $value
     */
    protected function parseValue(int|string|null $key, mixed $value): void
    {
        if ($value instanceof \Exception) {
            // Prepare the error response if we are dealing with an error.
            $this->success = false;
            $this->exceptions = $this->parseException($value);

        } elseif ($value instanceof HtmlResponse) {
            // Add HTML response (numeric keys are always integers).
            $key =  !$key || is_int($key) ? 'html' : $key;
            $this->content[$key] = \trim((string) $value);

        } elseif (null === $key) {
            // If the returned value was not an array, put the contents into data variable.
            $this->content['data'] = $value;

        } elseif (is_int($key)) {
            // If the key was an integer, also put the contents into data variable.
            $this->content['data'][$key] = $value;

        } else {
            $this->content[$key] = $value;
        }
    }

    /**
     * @param \Exception $e
     * @return array
     */
    protected function parseException(\Throwable $e): array
    {
        $this->code = $e->getCode();

        // Build data from exceptions.
        $exceptions = [];

        do {
            $exception = [
                'code' => $e->getCode(),
                'message' => $e->getMessage()
            ];

            if (GENESIS_DEBUG) {
                $exception += [
                    'type' => get_class($e),
                    'file' => $e->getFile(),
                    'line' => $e->getLine()
                ];
            }

            $exceptions[] = $exception;
            $e = $e->getPrevious();
        }
        while (GENESIS_DEBUG && $e);

        return $exceptions;
    }
}
