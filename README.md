# Email Template Editor for MCP

This module lets an AI client that speaks the [Model Context Protocol](https://modelcontextprotocol.io) work with the email templates of the Email Template Editor for Magento Open Source and Adobe Commerce. It adds six abilities to the store's MCP server. The editor and the MCP server work independently when this module is absent.

## What it does

A client connected to the store's MCP server can:

- find email templates and see the drafts and the published version each one has;
- read one template: its default body and subject, the version the editor opens, and the variables it declares;
- list the variables the editor offers for a template, and the themes;
- render a preview, the way the editor's preview renders it;
- save a draft.

The module never publishes. A saved draft waits until an administrator reviews it and publishes it in **Marketing** > **Communications** > **Email Template Editor**. No ability schedules, restores, deletes or switches a template on.

## Requirements

- PHP 8.1 or later
- Magento 2.4.x (Open Source or Adobe Commerce)
- `hryvinskyi/magento2-email-template-editor` 1.7 or later in the 1.x series
- `hryvinskyi/magento2-mcp-server` 1.6 or later in the 1.x series, with its own requirements

## Installation

Run these commands from the Magento root.

```bash
composer require hryvinskyi/magento2-email-template-editor-mcp:"^1.0"
bin/magento module:enable Hryvinskyi_ConfigurationFields Hryvinskyi_Base Hryvinskyi_AdminUi Hryvinskyi_DocumentExport Hryvinskyi_EmailTemplateEditor Hryvinskyi_McpServer Hryvinskyi_EmailTemplateEditorMcp
bin/magento setup:upgrade
bin/magento cache:flush
```

`module:enable` names the modules this one requires as well. Magento refuses to enable a module while one it requires is disabled. A module that is already enabled stays as it is.

To connect a client to the MCP server, follow the README of `hryvinskyi/magento2-mcp-server`: the page **Stores** > **Settings** > **MCP Server** gives the endpoint and the client configuration. The server is switched off after install: set **Enable MCP Server** to **Yes** under **Stores** > **Settings** > **Configuration** > **MCP Server** > **General**.

## Abilities

Every ability has the category `Hryvinskyi_EmailTemplateEditor`. A client finds them with `discover_abilities` and runs them with `execute_ability`.

| Ability | Access | Needs | Returns |
|---|---|---|---|
| `email_template_editor.template.get_list` | read | `Hryvinskyi_EmailTemplateEditor::editor` | The templates, each with its identifier, label, module, group, area and its versions for the store view |
| `email_template_editor.template.get` | read | `Hryvinskyi_EmailTemplateEditor::editor` | One template: default body, subject and styles, the current version, the declared variables, the drafts and the published version |
| `email_template_editor.variable.get_list` | read | `Hryvinskyi_EmailTemplateEditor::editor` | The variable groups the editor offers for the template |
| `email_template_editor.theme.get_list` | read | `Hryvinskyi_EmailTemplateEditor::editor` and `Hryvinskyi_EmailTemplateEditor::themes` | The themes, without their stylesheets |
| `email_template_editor.template.render` | read | `Hryvinskyi_EmailTemplateEditor::editor` | The rendered subject and HTML body |
| `email_template_editor.draft.save` | write | `Hryvinskyi_EmailTemplateEditor::editor` | The draft written into, and whether the save was forked |

A `store_id` is `0` for All Store Views, which is the default, or the id of a store view. A `template_id` must be an identifier that `email_template_editor.template.get_list` gives. A `draft_id` is the id of any stored version of the template, as `template.get_list` and `template.get` list them.

Every ability refuses an argument it does not take, an argument of the wrong type, and a required argument left out. The refusal names the argument, and nothing is written.

### `email_template_editor.template.get_list`

| Argument | Type | Default | Meaning |
|---|---|---|---|
| `store_id` | integer, 0 or more | `0` | The store view whose versions are listed. A store view also lists the versions of All Store Views. |
| `search` | string | none | Words that the identifier or the label must all hold, in any case. Leave it out to list every template. |

Each version holds its `draft_id` and, when the editor has them, its status, name, theme, schedule dates and the usernames of the administrators who created it and last edited it (`created_by`, `last_edited_by`). A customisation the store keeps in Magento's own email template table is listed as a version with `legacy: true` and a `legacy_id`.

### `email_template_editor.template.get`

| Argument | Type | Default | Meaning |
|---|---|---|---|
| `template_id` | string | required | The template's identifier. |
| `store_id` | integer, 0 or more | `0` | The store view. |
| `draft_id` | integer, 1 or more | none | A version to read as `current`. |
| `legacy_id` | integer, 1 or more | none | A legacy customisation to read as `current` when the store view has no managed version. Not with `draft_id`. |

Without `draft_id`, `current` is the version the editor opens: the store view's working draft, else its publication, each possibly of All Store Views. When the template has none, `current` holds the template's default body and subject, and its `draft_id` is `null`. With a `legacy_id` and no managed version, `current` holds the body and subject of that customisation, with `legacy: true` and `draft_id: null`. `current` also holds the status, custom CSS, theme id and draft name. `declared_variables` is a list of directives and labels.

### `email_template_editor.variable.get_list`

| Argument | Type | Default | Meaning |
|---|---|---|---|
| `template_id` | string | required | The template's identifier. |
| `store_id` | integer, 0 or more | `0` | The store view. |

The answer is a list of groups. Each group has a `code`, a `label` and its variables, each with a `label` and the `directive` to put into the body or subject, such as `{{var order.increment_id}}`.

### `email_template_editor.theme.get_list`

| Argument | Type | Default | Meaning |
|---|---|---|---|
| `store_id` | integer, 0 or more | none | A store view. The themes of that store view and of All Store Views are listed. Leave it out to list every theme. |

Each theme has a `theme_id`, a `name`, a `store_id` and `is_default`. A caller without the **Themes** permission is refused.

### `email_template_editor.template.render`

| Argument | Type | Default | Meaning |
|---|---|---|---|
| `template_id` | string | required | The template's identifier. |
| `store_id` | integer, 0 or more | `0` | The store view to render for. All Store Views renders as the default store view. |
| `draft_id` | integer, 1 or more | none | A stored version to render as it is stored. |
| `content` | string | none | A body to render that need not be saved. |
| `subject` | string | none | The subject to render with `content`. |
| `custom_css` | string | none | CSS to inline into the body rendered from `content`. |
| `theme_id` | integer, 1 or more | none | The theme to render with. |
| `sample_data` | object | `{}` | Where the variables come from, as below. |

Send exactly one of `draft_id` and `content`. A call that sends `subject` or `custom_css` with `draft_id` is refused, because a stored version is rendered as it is stored. To preview a change, send it with `content`.

The theme is the one `theme_id` names, else the stored version's theme, else none, and the editor then uses the store's default theme.

A stored version keeps the utility CSS that the editor last compiled for it. A draft saved through this module is styled by the utility classes of its earlier body until it is opened in the editor. Utility classes do not style content that is sent unsaved. Use inline styles and `custom_css` there.

`sample_data` takes these members, and no others:

| Member | Type | Default | Meaning |
|---|---|---|---|
| `source` | string | `mock` | The sample data source: `mock`, `custom`, `last_order`, `last_customer` or `specific_order`, or the code of a source another module adds to the editor. |
| `entity_id` | string | none | The record a source that reads one is pointed at, such as an order id. |
| `variables` | object | none | Values typed over the sample, by variable name. |

The answer holds the rendered `subject` and `body`. See *Previews and personal data* for what is refused while personal data is hidden.

### `email_template_editor.draft.save`

| Argument | Type | Default | Meaning |
|---|---|---|---|
| `template_id` | string | required | The template's identifier. |
| `store_id` | integer, 0 or more | `0` | The store view. |
| `content` | string | required | The whole body. Not blank. |
| `subject` | string | stored value | The subject. Send it empty to clear it. |
| `custom_css` | string | stored value | CSS inlined into the email. Send it empty to clear it. |
| `theme_id` | integer, 1 or more | stored value | The theme of the draft. It must name a theme. |
| `draft_id` | integer, 1 or more | none | The version the client read. Not with `new_draft` or `legacy_id`. |
| `legacy_id` | integer, 1 or more | none | The legacy customisation the client read. Not with `draft_id`. |
| `new_draft` | boolean | `false` | Start a new draft named `draft_name`. Not with `draft_id`. |
| `draft_name` | string | none | The name of the new draft. Required with `new_draft` set to `true`, and refused without it. Not blank. |

The answer holds `draft_id`, `draft_name`, `forked`, `template_id`, `store_id` and a `message` that says the draft is saved and not published.

## Writing drafts

The MCP server is in read-only mode after install, and read-only mode blocks `email_template_editor.draft.save`. The five other abilities only read and keep working. To let a client save drafts, set **Read-only Mode** to **No** under **Stores** > **Settings** > **Configuration** > **MCP Server** > **General**. Give the client a token whose role holds only the resources it needs.

The client sends the body whole on every save. It reads the current body with `template.get`, changes it and sends it back.

### Where a save goes

An administrator who has a template open in the editor keeps saving into the template's working draft. A client that wrote into the same draft would overwrite those edits, and the editor would overwrite the client's. So a save goes into a draft of its own, the template's **MCP draft** of the store view: a draft of that store view named `MCP draft`.

| The call sends | The body goes to |
|---|---|
| Neither `draft_id` nor `new_draft` | The store view's MCP draft. The first save creates it, and later saves write into it while the caller is its last editor. |
| A `draft_id` of a draft of the same store view | That draft. |
| A `draft_id` of a published or scheduled version, or of All Store Views when the call names a store view | The MCP draft, which starts from that version. The answer says `forked: true`. |
| `new_draft: true` with a `draft_name` | A new draft with that name. |

The save never reaches the working draft the editor opened, unless the call names that draft. A save into a draft that exists is written into exactly that row, and the checks are made again under the editor's lock:

- The MCP draft: when it was edited by someone else, published or deleted while the save waited, the save starts a new MCP draft and the answer says `started_new: true`.
- A draft named with `draft_id`: it is written into whoever edited it last. When it was published or deleted meanwhile, the save is refused with nothing written, and the client reads the template again.

When a save creates a draft (the MCP draft, or a new named one), the fields the call leaves out start as a copy of the version the client read. That is the version `draft_id` or `legacy_id` names, else the version `template.get` shows as `current`. The copied fields are the subject, the custom CSS and the theme. When the version has no subject, the draft starts with the template's default subject. In a draft that exists, a field the call leaves out keeps its stored value, and a subject or custom CSS sent empty is cleared.

A template that the store customised in Magento's own email template table is listed with a `legacy_id`. Read it with `template.get` and that `legacy_id` first. Then send the same `legacy_id` to `draft.save`, so that the MCP draft starts from the customisation and not from the default body.

A draft's name is the editor's to change. A name is taken only with `new_draft: true`. An administrator who renames the MCP draft makes the next save start a new one.

A subject or a draft name longer than 255 characters is refused: the editor stores 255.

Utility classes are not compiled by this module. The editor compiles them when an administrator opens the draft.

### What an administrator sees

- The editor treats the newest draft of a store view as its working draft. After a client's first save, that is the MCP draft. The editor opens it when no draft is chosen, an edit of the published version is saved into it, and a version restored from the history is written into it.
- A client writes into the MCP draft only while the account it calls as, as recorded through MCP, is the draft's last editor. An administrator's edit in the editor, another administrator account or an integration makes the client's next save start a new MCP draft and leave the edited one as it is. The answer then says `started_new: true`. A client that calls as an administrator is recorded as `<username> (MCP)`, so the same administrator's own edit in the editor counts as another editor's.
- Clients that call as the same administrator account share that account's MCP draft: a save by one writes over the other's.
- A draft the client names with `draft_id` is written into whoever edited it last.
- The usernames of the administrators who created and last edited a version are part of every answer. They are given whether or not personal data is hidden.

## Who is recorded

A draft stores who created it and who last edited it.

| Caller | Recorded as |
|---|---|
| An administrator (stdio, or an admin token) | The administrator's id, with the name `<username> (MCP)`, so the editor shows which changes came through MCP |
| An integration | `<integration name> (integration)`, with no administrator id |
| Any other caller, or an account whose name cannot be read | No author |

An integration is never recorded as an administrator account.

## Previews and personal data

A rendered preview is one string of HTML. The MCP server hides personal data by the key it sits under, so it cannot see a customer's name or address inside that string. The server hides personal data after install. While it hides personal data from `email_template_editor.template.render`, a preview is accepted only when nothing in it can read a stored record:

- **The sample data source reads no stored record.** The sources on the record-free list are `mock` and `custom`. `last_order`, `last_customer`, `specific_order` and any source that is not on the list are refused. The refusal names the sources the ability accepts. A source is matched by the code its provider answers.
- **The body and the subject hold no `{{block}}` or `{{widget}}` directive**, whatever the source. Such a directive builds a block that can load a stored record by an id the template passes. Magento's order items block, for example, loads the order named by `order_id`.
- **The body and the subject include no stored email template other than the store's email header and footer**, whatever the source. A `{{template config_path="…"}}` directive renders the stored template with the preview's variables, and the `{{layout}}` directives inside it run for real: the order email, for example, loads the order's items. `{{template config_path="design/email/header_template"}}` and `{{template config_path="design/email/footer_template"}}` are accepted in exactly that form, with no other parameter. A module adds a path to the `includableConfigPaths` argument of the same class in its `di.xml`, only for a template that reads no record. A store whose header or footer is a custom template with `{{layout}}` directives would have them run.
- **The subject holds no `{{layout}}` directive, and the body holds none except with `mock`.** With `mock`, the editor shows a `{{layout handle="…"}}` directive in the body as a placeholder, and that form is accepted. A layout directive with a brace inside it, before its closing `}}`, is refused.

The rules apply to the body and subject that will be rendered, whether the client sent them or the stored version holds them. A directive is recognised by its name as Magento's email filter reads it: the letters after `{{`, in any case. So `{{LAYOUT …}}`, `{{layout_x=1 …}}` and `{{block2 …}}` are a layout and a block directive. A refusal names the directive and says that it can read stored records while personal data is hidden.

When the MCP server does not hide personal data from the ability, every source of the editor and every directive is accepted.

### Show real records in previews

An administrator with the **Manage ability exposure** permission chooses how real records reach previews, under **Stores** > **Settings** > **MCP Server**.

- To let one ability show them, select `email_template_editor.template.render` in the ability catalog and choose **Show personal data**.
- To let every ability show them, set **Hide Personal Data** to **No** under **Stores** > **Settings** > **Configuration** > **MCP Server** > **Personal Data**.

Either way, the rendered email, with a customer's name and address in it, goes to the client and from there to the client's AI provider. Make sure a data processing agreement with that provider covers it.

### Add a record-free source

A module that adds a sample data source to the editor's pool, and whose source reads no stored record, adds its code to the list in its `di.xml`. Until a code is listed, the source is refused while personal data is hidden.

```xml
<type name="Hryvinskyi\EmailTemplateEditorMcp\Model\Preview\RecordFreePreview">
    <arguments>
        <argument name="recordFreeSources" xsi:type="array">
            <item name="fixture" xsi:type="string">fixture</item>
        </argument>
    </arguments>
</type>
```

The value is the code the provider's `getCode()` returns. A code that no provider answers is ignored. List only a source that reads no order, customer or other stored record.

## Permissions

The editor's ACL resources decide what a caller may do. Grant them under **System** > **Permissions** > **User Roles** > **Role Resources**, in the role of the admin user or the integration the client uses.

| Resource | ID | Needed by |
|---|---|---|
| **Marketing** > **Email Template Editor** > **Editor** | `Hryvinskyi_EmailTemplateEditor::editor` | All six abilities |
| **Marketing** > **Email Template Editor** > **Themes** | `Hryvinskyi_EmailTemplateEditor::themes` | `email_template_editor.theme.get_list` |

The caller also needs the MCP server's own resource, **Use the MCP endpoint** (`Hryvinskyi_McpServer::access`), to call the endpoint at all.

The exposure rules of the MCP server apply to these abilities as they apply to any other: the deny-list, confirmation, sections, read-only mode and the personal data setting.

## Author

**Volodymyr Hryvinskyi**
- Email: volodymyr@hryvinskyi.com
- GitHub: https://github.com/hryvinskyi

## License

This module is licensed under the [MIT License](LICENSE).

## Support

For issues, feature requests, or questions, please contact the author or submit an issue on GitHub.
