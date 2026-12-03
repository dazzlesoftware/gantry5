<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Support;

use Genesis\Component\Request\Input;
use Genesis\Framework\Request;

/**
 * An administration request with the given method, query and post data, without
 * touching the PHP superglobals ($_GET, $_POST, ...). Controllers read it from
 * $container['request'] as they read the request the CMS received.
 */
final class AdminRequest extends Request
{
    /**
     * @param array<string, mixed> $get
     * @param array<string, mixed> $post
     */
    public function __construct(private string $requestMethod = 'GET', private array $getData = [], private array $postData = [])
    {
        parent::__construct();
    }

    protected function init(): void
    {
        // Input keeps a reference to its array (as to the superglobals).
        $cookie = [];
        $server = ['REQUEST_METHOD' => strtoupper($this->requestMethod)];
        $request = $this->getData + $this->postData;
        $this->get = new Input($this->getData);
        $this->post = new Input($this->postData);
        $this->cookie = new Input($cookie);
        $this->server = new Input($server);
        $this->request = new Input($request);
        // Uploads: the test sets $_FILES before the request, as PHP does.
        $files = $_FILES;
        $this->files = new Input($files);
    }
}
