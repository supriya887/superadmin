<?php

namespace App\Session;

use Carbon\Carbon;
use Illuminate\Filesystem\Filesystem;
use SessionHandlerInterface;
use Symfony\Component\Finder\Finder;

/**
 * File session handler with create_sid() / validateId() for PHP 8.4+ / 9.0.
 * Replaces Illuminate\Session\FileSessionHandler which currently triggers:
 * "Class ... FileSessionHandler implementing SessionHandlerInterface is missing the create_sid() method"
 */
class CompatibleFileSessionHandler implements SessionHandlerInterface
{
    public function __construct(
        protected Filesystem $files,
        protected string $path,
        protected int $minutes
    ) {
    }

    public function open($savePath, $sessionName): bool
    {
        return true;
    }

    public function close(): bool
    {
        return true;
    }

    public function create_sid(): string
    {
        $id = function_exists('session_create_id') ? session_create_id() : null;

        if (is_string($id) && $id !== '') {
            return $id;
        }

        return bin2hex(random_bytes(20));
    }

    public function validateId($id): bool
    {
        return is_string($id)
            && $id !== ''
            && $this->files->isFile($this->path.'/'.$id);
    }

    public function read($sessionId): string|false
    {
        if ($this->files->isFile($path = $this->path.'/'.$sessionId) &&
            $this->files->lastModified($path) >= Carbon::now()->subMinutes($this->minutes)->getTimestamp()) {
            return $this->files->sharedGet($path);
        }

        return '';
    }

    public function write($sessionId, $data): bool
    {
        $this->files->put($this->path.'/'.$sessionId, $data, true);

        return true;
    }

    public function destroy($sessionId): bool
    {
        $this->files->delete($this->path.'/'.$sessionId);

        return true;
    }

    public function gc($lifetime): int
    {
        $files = Finder::create()
            ->in($this->path)
            ->files()
            ->ignoreDotFiles(true)
            ->date('<= now - '.$lifetime.' seconds');

        $deletedSessions = 0;

        foreach ($files as $file) {
            $this->files->delete($file->getRealPath());
            $deletedSessions++;
        }

        return $deletedSessions;
    }
}
