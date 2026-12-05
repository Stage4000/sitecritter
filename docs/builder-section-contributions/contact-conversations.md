# Contact conversations

Three proposed contact-form layouts using only the existing typed form record. These remain uncounted until actual editor, public submission, preview and release checks pass.

| Stable ID | Visitor task | Distinct hierarchy |
| --- | --- | --- |
| `section-form-message-workspace` | Send a project question with enough context to begin discussing its scope. | Identity fields form a vertical rail beside a larger message workspace. The native handling note and send action follow below. This is not an introductory sidebar beside an ordinary stacked form. |
| `section-form-enquiry-ledger` | Ask a practical workshop question before choosing a session. | Each native field becomes a labeled horizontal record, with its label in a dedicated track and its control alongside. Message, handling note and action finish the same record. |
| `section-form-reply-rail` | Discuss community-program suitability or participation arrangements. | A band of identity fields sits above the message panel. The native handling note and send action occupy a separate adjacent rail, rather than appearing as full-width rows beneath the textarea. |

The parser fields are `type`, `heading`, `intro`, `enabled`, `collect_phone`, `submit_label`, `success_message`, `layout` and `style`. The ordinary form `layout` is `split`; the exact new ID is in `style.layout`. Each preset is enabled, includes the optional phone field and supplies complete task-specific introductory copy. Every send label is at most 26 characters. No guarantee or response-time promise is made.

The existing renderer's actual public form remains a POST form with its original action, hidden `contact_extra` honeypot, associated Name/Email/Phone/Message labels, required attributes, limits, autocomplete, optional-phone indication, native handling note and submit button. CSS adds no fields, consent claims, custom submission controls or fake status. It does not remove or restyle the hidden input into a visible control. Existing focus behavior remains. Preview continues to use the renderer's inactive container and disabled button, with both preview notices visible in the introductory area.

Every selector uses exact `[data-builder-block][data-layout="section-form-…"]` scoping because the actual renderer emits a section identified as contact, without a special form type class. Styling works with the native `.contact-shell` and `.contact-form` wrappers. Mobile remains a single-column form. At 768px, the three distinct structures open. Phone-off edits have explicit fallbacks, without adding a dummy field or changing the native form order. Keyboard order remains Name, Email, optional Phone, Message, Send.

The existing inquiry-sheet uses a heading above a field grid; the baseline split places introductory copy beside a form; stacked is a single reading column. These candidates change the internal relationship of identity fields, message and handling/action areas rather than recoloring those earlier shells.

Source/schema, typed-field, native-renderer, required-field/honeypot and responsive smoke checks are recorded in the handoff. Full owner integration must also verify native form editing, phone-on/off edits, preview notices, keyboard and 200% text, real validation/retention and sending, no-JavaScript behavior, unique contact placement, and checked release. Existing submission and privacy rules remain authoritative.

The final isolated native-renderer smoke passed 144 form cases at 320/768/1200px, with native and Bootstrap-decorated containers, public/preview rendering, phone on/off and normal/long copy. It verified complete visible bounds, no document overflow, native label associations, required Name/Email/Message, hidden public honeypot, the original POST method, disabled preview buttons and 44px submit height. Desktop screenshots of all three structures were visually inspected. No real form submission or publishing operation occurred.
