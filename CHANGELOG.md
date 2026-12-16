# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.0.0] - 2026-12-16

### Added
- Six abilities for `hryvinskyi/magento2-mcp-server`, registered in its ability pool:
  - `email_template_editor.template.get_list` lists the editor's templates with the versions of a store view, and finds templates by words in their identifier or label.
  - `email_template_editor.template.get` reads one template: its default body and subject, the version the editor opens, the declared variables, the drafts and the published version. A `legacy_id` reads a customisation kept in Magento's own email template table.
  - `email_template_editor.variable.get_list` lists the variable groups the editor offers for a template.
  - `email_template_editor.theme.get_list` lists the editor's themes, without their stylesheets. It needs the editor's Themes permission as well.
  - `email_template_editor.template.render` renders a stored version or a body the client sends, with the subject, custom CSS, theme and sample data source of the call.
  - `email_template_editor.draft.save` stores a body as a draft and never publishes. Without a `draft_id` it writes into the template's draft named `MCP draft` for the store view, so it never overwrites the working draft an administrator has open. It writes into the MCP draft only while the account it calls as is that draft's last editor, checked again under the editor's lock; when someone else edited it, or it was published or deleted meanwhile, it starts a new MCP draft and answers `started_new: true`. `new_draft` with `draft_name` starts a draft of its own. A save into a draft named with `draft_id` writes into exactly that row and is refused, with nothing written, when the draft was published or deleted meanwhile. A subject or draft name longer than 255 characters is refused.
- While the MCP server hides personal data from the render ability, a preview is accepted only when it reads no stored record: its sample data source is on the record-free list (`mock` and `custom`, extended in `di.xml`), neither the body nor the subject holds a `{{block}}` or `{{widget}}` directive, and neither includes a stored email template other than the store's email header and footer (`includableConfigPaths` in `di.xml`). A `{{layout}}` directive is accepted only in the body with `mock`, in the form the editor shows as a placeholder. With personal data shown to the ability, every source and directive is accepted.
- A draft is recorded under its caller: an administrator by id with the name `<username> (MCP)`, an integration as `<integration name> (integration)` with no administrator id.
- Every ability refuses an argument it does not take, a template identifier or store view that does not exist, and a `draft_id`, `legacy_id` or `theme_id` that names nothing it may use, before it reads or writes anything.
