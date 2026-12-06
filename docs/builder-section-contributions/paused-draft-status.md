# Professional invitation batch handoff

The verified inventory is now 288. Eight additional professional-invitation designs were saved when the user asked to push everything and pause. They are registered in the shared picker. Browser checks exposed a desktop grid cascade bug that collapsed quote and source columns; the corrected selectors keep the intended split and fully readable text. The eight designs passed independent review of the phone and desktop renders and now count toward the technical inventory. No additional user approvals are claimed. Keep the PR draft.

- `section-testimonials-statement-image-diptychs`
- `section-testimonials-illustrated-quote-covers`
- `section-testimonials-working-principle-trail`
- `section-cta-consultation-statement`
- `section-cta-title-led-invitation`
- `section-cta-enquiry-tab-header`
- `section-form-enquiry-pavilion`
- `section-form-brief-first-contact-spread`

On sc-dev, the corrected styles passed 342 saved and checked renders and 342 enlarged-text reflows from 57 scenarios at 320, 768 and 1,200 px. All eight passed native shared-picker insertion and Undo. Two real mixed-category editor pages passed with the corrected styles, each using a different form and verifying saved preview and checked output at 320, 768 and 1,200 px. Set BUILDER_AUTHORED_IDS to the eight stable IDs for the render matrix. Use BUILDER_EDITOR_MIXED_IDS for focused, mixed-category editor runs; use one form per run, with other authored categories included. The default CI fixture still covers the original 24-design mixed page. No merge or deployment.
