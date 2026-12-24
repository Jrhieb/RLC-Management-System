import "./scroll-reveal.js";
// Nire-register ng imports na ito ang staff browser features mula sa shared Vite entry.
import "./attendance-workspace.js";
import "./nfc-registration.js";
import "./beneficiary-registry.js";
import "./account-notifications.js";
import "./caseload-dashboard.js";
import "./registration-email.js";
import "./toasts";
import { guardForms } from "./form-guard.js";
import { formSteps } from "./form-steps.js";

import "./phone-drawer.js";

guardForms();
formSteps();
