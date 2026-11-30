/**
 * Side-effect module: registers the chunk translations as soon as it is
 * evaluated. Entry files import it first, so the locale data is in place
 * before any other module runs a `__()` call at load time.
 */
import { applyChunkTranslations } from './chunkTranslations';

applyChunkTranslations( window.burst_settings?.json_translations );
