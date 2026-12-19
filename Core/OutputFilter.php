<?php

namespace Kanboard\Plugin\Veil\Core;

/**
 * The output-buffer callback (spec R2). It holds every chunk and scrubs the whole body once, at the final phase, so
 * no term or tag is split. If scrubbing fails it returns the neutral page, never the original body.
 */
final class OutputFilter
{
    private string $held = '';

    /**
     * @param \Closure(): Scrubber $scrubber built lazily, at the final phase
     * @param \Closure(): list<string> $headers the response headers (headers_list in production)
     */
    public function __construct(
        private \Closure $scrubber,
        private \Closure $headers,
        private bool $xhr,
        private string $failurePage,
    ) {
    }

    public function callback(string $chunk, int $phase): string
    {
        if ($phase & PHP_OUTPUT_HANDLER_CLEAN) {
            $this->held = '';
            $chunk = '';
        }
        $this->held .= $chunk;
        if (!($phase & PHP_OUTPUT_HANDLER_FINAL)) {
            return '';
        }
        $body = $this->held;
        $this->held = '';
        try {
            return $this->filter($body);
        } catch (\Throwable) {
            return $this->failurePage;
        }
    }

    public function filter(string $body): string
    {
        if ($body === '') {
            return '';
        }
        $type = $this->contentType();
        if ($type === null || str_starts_with($type, 'text/html')) {
            return ($this->scrubber)()->html($body);
        }
        if (str_starts_with($type, 'application/json')) {
            return $this->xhr ? ($this->scrubber)()->json($body) : $body;
        }

        return $body;
    }

    /**
     * Called from a shutdown function, which runs before PHP destroys objects (the database connection included):
     * close any buffer opened above ours, then ours, so the final phase runs while everything is still alive.
     */
    public function flushFromShutdown(): void
    {
        $handlers = ob_list_handlers();
        $mine = array_search(self::class . '::callback', $handlers, true);
        if ($mine === false) {
            return;
        }
        while (ob_get_level() > $mine) {
            ob_end_flush();
        }
    }

    private function contentType(): ?string
    {
        foreach (($this->headers)() as $header) {
            if (stripos($header, 'content-type:') === 0) {
                return strtolower(trim(substr($header, 13)));
            }
        }

        return null;
    }
}
