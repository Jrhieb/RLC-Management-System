// Sine-signal sa browser kapag available na ang passkey client para makapagpatuloy ang mga component na naghihintay.
import { Passkeys } from '@laravel/passkeys';

window.Passkeys = Passkeys;
window.dispatchEvent(new CustomEvent('passkeys:ready'));
