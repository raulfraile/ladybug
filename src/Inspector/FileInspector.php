<?php

declare(strict_types=1);

namespace Ladybug\Inspector;

use Ladybug\Node\CollectionNode;
use Ladybug\Node\Item;
use Ladybug\Node\Node;

/**
 * Path, size, permissions and dates of open files.
 *
 * @internal
 */
final class FileInspector implements Inspector
{
    #[\Override]
    public function inspect(mixed $value, \Closure $analyze): ?Node
    {
        if (!is_resource($value) || 'stream' !== get_resource_type($value)) {
            return null;
        }

        $meta = stream_get_meta_data($value);
        $data = ['path' => $meta['uri'] ?? null, 'open mode' => $meta['mode']];

        $path = 'STDIO' === $meta['stream_type'] ? realpath($meta['uri'] ?? '') : false;
        $stat = false !== $path && is_file($path) ? fstat($value) : false;

        if (false !== $path && false !== $stat) {
            $data = [
                'path' => $path,
                'mime type' => $this->mimeType($path),
                'open mode' => $meta['mode'],
                'permissions' => $this->permissions($stat['mode']),
                'size' => $this->size($stat['size']),
                'accessed' => date('c', $stat['atime']),
                'modified' => date('c', $stat['mtime']),
                'uid' => $stat['uid'],
                'gid' => $stat['gid'],
            ];
        }

        $data = array_filter($data, static fn(int|string|null $item): bool => null !== $item);

        return new CollectionNode(false !== $stat ? 'File' : 'Stream', array_map(
            static fn(string $key, int|string $item): Item => new Item($key, $analyze($item)),
            array_keys($data),
            $data,
        ));
    }

    private function mimeType(string $path): ?string
    {
        if (!extension_loaded('fileinfo')) {
            return null;
        }

        return new \finfo(FILEINFO_MIME_TYPE)->file($path) ?: null;
    }

    private function permissions(int $mode): string
    {
        $result = '';
        foreach (str_split('rwxrwxrwx') as $position => $letter) {
            $result .= $mode & (0o400 >> $position) ? $letter : '-';
        }

        return $result;
    }

    private function size(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $unit = $bytes > 0 ? min((int) log($bytes, 1024), count($units) - 1) : 0;

        return round($bytes / 1024 ** $unit, 2).' '.$units[$unit];
    }
}
