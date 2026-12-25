# Examples

| Script | Shows | Needs server? |
|---|---|---|
| `custom-storage.php` | both contracts against the core's in-memory storages, then the nonce contract against a storage that ignores case, with the violation it reports | no |

```bash
docker run --rm -v "$PWD":/app -w /app composer:2 php examples/custom-storage.php
```
