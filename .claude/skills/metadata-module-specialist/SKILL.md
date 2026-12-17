---
name: metadata-module-specialist
description: Create or adjust the SpiceCRM UI metadata of a module — details view, list view, record view tabs, related-tab subpanels, componentsets, fieldsets, actionsets, UI roles, admin components, and object/module repository entries for new frontend components. Use whenever the user asks to build or change a module's details view, list view, tabs, subpanels, field layout, or expose a new frontend component/field/action in the UI metadata, or create or change an admin component (`sysuiadmincomponents`).
---

# Metadata Module Specialist

Creates and edits the `sysui*` UI wiring for a module: `sysuicomponentmoduleconf`,
componentsets, fieldsets, actionsets, subpanels, roles, admin components, and
`sysuiobjectrepository` / `sysuimodulerepository` entries. The data model itself (dictionary,
fields, domains, indexes, relationships) is the **metadata-dictionary-specialist** skill's
job — fields referenced in a fieldset must already exist in the dictionary.

> Sibling skill: **metadata-dictionary-specialist**. If the task also needs the other half (a
> new module needs both its data model *and* its views), run both — dictionary first, then
> views.

## Self-extension

This skill is expected to grow. Whenever a task requires creating a kind of metadata this
file doesn't already document — a table/pattern not covered below, a new naming convention,
a componentset shape, a lookup, etc. — figure out the correct approach (inspect the schema,
find comparable existing rows, ask the user if genuinely ambiguous), then:
1. Do the work.
2. **Before editing**, show the user the exact text you intend to add/change and which
   section it goes in, and wait for their explicit agreement. Only after they agree, apply
   the edit to this `SKILL.md`, in the same style as the rest of the file (concrete table/column
   names, lookups, examples — not vague prose). Never write an id, host, customer name or
   other value that only holds for one installation into this file: describe how to look it
   up instead.
3. Tell the user explicitly that you extended the skill file and summarize what was added.
   The file is part of the repository, so the change is committed like any other code change.

## Connection

DB credentials are in `api/config.php` (`$spice_config['dbconfig']`: `db_host_name`,
`db_port`, `db_user_name`, `db_password`, `db_name`). Connect with the `mysql` CLI (or an
available DB MCP tool) using those credentials against the database named in `db_name`
**for reads/inspection only** — to check existing rows and ids, and to verify what was
written. When no client is installed on the host but the app runs in a container, run the
client inside that container (`docker exec -i <container> mysql …`).

**Global tables by default, custom tables only when explicitly asked.** Always write to the
plain global `sys*` / `sysui*` / `syslanguage*` tables covered in this file — unless the user
explicitly asks for custom config, then write the same rows to the custom counterparts
instead. The custom tables are a site-override layer with the identical column shape; the
name gets `custom` inserted after the `sys`/`sysui`/`syslanguage` prefix:
- `sysuicomponentmoduleconf` → `sysuicustomcomponentmoduleconf`, likewise
  `sysuicustomcomponentsets`, `sysuicustomcomponentsetscomponents`, `sysuicustomfieldsets`,
  `sysuicustomfieldsetsitems`, `sysuicustomactionsets`, `sysuicustomactionsetitems`,
  `sysuicustomobjectrepository`, `sysuicustommodulerepository`, `sysuicustomfieldtypemapping`,
  `sysuicustomroles`, `sysuicustomrolemodules`
- `syslanguagelabels` → `syslanguagecustomlabels`, `syslanguagetranslations` →
  `syslanguagecustomtranslations`
- dictionary/domain tables → `syscustom*` (see the metadata-dictionary-specialist skill)

Don't mix layers within one feature: when custom is asked for, put all of its rows (UI
wiring, labels, roles) into the custom tables. Custom rows may reference global rows (e.g. a
custom componentset reusing a global fieldset id, or a global label key) — that's fine. When
the user asks for custom config "without package/version", leave `version`/`package` `NULL`
and skip the stamping check (step 11) for those rows.

## Required inputs — ask if not given

Before scaffolding, confirm with the user (don't guess, don't leave silently blank):
- **package** and **version** to stamp on every created record
- module name, and the fields to show (they must exist in the dictionary)
- any related modules and the relationship cardinality (1:M or N:M)
- id generation: uiconfig ids are GUIDs — generate them lowercase (e.g.
  `uuidgen | tr '[:upper:]' '[:lower:]'`), matching the format of existing rows in the target
  table

## Naming and labels

- **Module names are always camelCase** (e.g. `SecretsVault`/`SecretsVaults`, never
  `secretsVault` or `secrets_vault`) — but which of singular/plural to use where is not
  interchangeable: `sysdictionarydefinitions.name` (and `sysmodules.bean`) is **singular**
  (`CompanyCodeAsset`), while every UI-facing table (`sysmodules.module`,
  `sysuicomponentmoduleconf.module`, `sysuifieldsets.module`, `sysuicomponentsets.module`, the
  `"object"` key in `ObjectRelatedlistList`-style `componentconfig`) uses the **plural** form
  (`CompanyCodeAssets`). Verify both forms against a real row before writing either.
- Anything user-facing (a fieldset/componentset/actionset title shown in the UI, a tab name,
  etc.) must go through the label system, never a hardcoded string:
  1. Check `syslanguagelabels` for an existing label that already fits — reuse it before
     creating a new one.
  2. If none fits, create the `syslanguagelabels` row (the label key, e.g. `LBL_SECRET_NAME`).
  3. Add both an English and a German row in `syslanguagetranslations` for it.
  4. Reference the label **key** (not the translated text) in the column or config that needs
     it.
- **Same rule for any new frontend component's HTML template** — every piece of user-facing
  text (`<system-label label="LBL_..."/>`, button text, placeholders, empty-state messages,
  confirm/toast text, etc.) must resolve to a label key, never a hardcoded string, per the
  project `CLAUDE.md` Labels rule. Before minting a new key:
  1. Check whether an already-frequently-used generic label already covers it — e.g.
     `LBL_DATA_SAVED` (save confirmation), `LBL_NAME`, `MSG_NO_RECORDS_FOUND` (empty list),
     `LBL_MAKE_SELECTION` (prompt to select) — see the project `CLAUDE.md` "Use existing
     labels" list, and `SELECT * FROM syslanguagelabels WHERE name LIKE '%...%'` for others.
  2. Only when nothing existing fits: create the `syslanguagelabels` row plus English and
     German rows in `syslanguagetranslations`, same as any other new label, then reference
     the key in the template/component.

## Reference data

**Never write a GUID from memory or from this file into SQL or a `componentconfig`.** The
generic (`module = '*'`) componentsets, fieldsets and actionsets below are resolved by their
name in the target database at the time of the run. Look the id up first and write the
result into the `componentconfig` JSON (JSON values can't hold a subselect).

**Generic componentsets** — `SELECT id FROM sysuicomponentsets WHERE module = '*' AND name = '<name>'`:

| name | used as |
|---|---|
| `Default Detail View Header` | `header` of `ObjectRecordView` |
| `DetailView ObjectRecordViewDetail1` | `main` of `ObjectRecordView` |
| `Default Main Tab Container first Detail then related` | `main` of `ObjectRecordViewDetail1` (Details + Related tabs only) |
| `Default Details tab` | tab content rendering a bare `ObjectRecordDetails` |
| `Default Related Tab` | tab content rendering a bare `ObjectRelateContainer` |

Names are compared case-insensitively by MySQL, and some exist more than once in different
spellings or packages (e.g. `Default Details tab`). When a lookup returns more than one row,
take the one whose items match the purpose above (`SELECT component, componentconfig FROM
sysuicomponentsetscomponents WHERE componentset_id = '<id>'`) and ask the user when that is
still ambiguous.

**Generic actionsets** — `SELECT id FROM sysuiactionsets WHERE module = '*' AND name = '<name>'`:

| name | actions |
|---|---|
| `ObjectListHeaderActionset` | the list view header |
| `Subpanel select only` | `SELECT` — link an existing record |
| `Subpanel new only` | `NEWRELATED` — create a new related record |
| `Subpanel default` | `NEWRELATED` and `SELECT` |
| `ObjectRelatedListItem` | per-row `EDIT`, `ObjectActionRemoveButton`, `CANCEL`, `SAVERELATED` |

**Generic fieldsets** — `SELECT id FROM sysuifieldsets WHERE module = '*' AND name = '<name>'`:

| name | used for |
|---|---|
| `just name field` | a minimal subpanel showing only the name, linking to the record |

**Constants**
| Thing | Value |
|---|---|
| `sysuicomponentmoduleconf.role_id` for "applies to all roles" | `*` |
| `syslanguagetranslations.syslanguage` | confirm the codes with `SELECT DISTINCT syslanguage FROM syslanguagetranslations` (e.g. `en_us`, `de_DE`) |

**Table shapes** (columns beyond `id`/`version`/`package`, confirm with `DESCRIBE` if in doubt).
**Required** lists the columns every new row must fill: the database's `NOT NULL` columns plus
the ones the loaders need although the database allows `NULL`. On top of the columns listed,
every row of a global table always needs `id`, `version` and `package`, although the database
allows `NULL` in `version` and `package`: a row without them is not exported with its package
and disappears on the next reference reload. Only `syslanguagelabels` and
`syslanguagetranslations` have no such columns (see **11. Stamping**).
- `sysuicomponentmoduleconf`: `role_id`, `module`, `component`, `componentconfig` (JSON string)
  — required: `role_id` (`*` for all roles), `module` (`*` for all modules), `component`
- `sysuicomponentsets`: `name`, `module` — required: both
- `sysuicomponentsetscomponents`: `componentset_id`, `sequence`, `component`, `componentconfig`
  — required: `componentset_id`, `sequence`, `component`
- `sysuifieldsets`: `module`, `name` — required: both
- `sysuifieldsetsitems`: `fieldset_id`, `sequence`, `field`, `fieldset` (nested fieldset id, if
  this item is itself a row/fieldset), `fieldconfig` — required: `fieldset_id`, `sequence`, and
  exactly one of `field` or `fieldset`
- `sysuiactionsets`: `module`, `name`, `grouped` — required: `module`, `name`
- `sysuiactionsetitems`: `actionset_id`, `sequence`, `action`, `component`, `actionconfig`,
  `singlebutton`, `requiredmodelstate` — required: `actionset_id`, `sequence`, and either
  `action` (a standard action, e.g. `EDIT`) or `component` (a component with its own
  `sysuiobjectrepository` row); `action` wins when both are set
- `sysuiobjectrepository`: `object`, `module`, `component`, `deprecated`, `description`,
  `componentconfig` — required: `object`, `component` and `module`, although the database
  allows `NULL` in all three. `object` is the key the component is resolved by and `component`
  holds the same value: both are the exact class name of the component. `module` is the
  `sysuimodulerepository.id` of the NgModule that declares it. A row without `object` is never
  found, and one without `module` renders "Component … Missing"
- `sysuimodulerepository`: `module`, `path`, `description` — required: `module` (the NgModule
  class name), `path`
- `sysuifieldtypemapping`: `fieldtype`, `component` — required: both
- `syslanguagelabels`: `name` (the label key, e.g. `LBL_SECRET_NAME`) — no translation text
  here — required: `name`
- `syslanguagetranslations`: `syslanguagelabel_id`, `syslanguage`, `translation_default`,
  `translation_short`, `translation_long` — required: `syslanguagelabel_id`, `syslanguage`,
  `translation_default`

Typical `componentconfig` shapes: for `ObjectRecordDetails` `{"componentset":"<componentset id>"}`;
for `ObjectList` `{"fieldset":"<fieldset id>","actionset":"<actionset id>"}`.

## Workflow

### 1. UI — Details view

1. `sysuicomponentmoduleconf` row for the module, component `ObjectRecordDetails`, `role_id`
   = `*`, with `componentconfig` = `{"componentset":"<new componentset id>"}`.
2. `sysuicomponentsets` + `sysuicomponentsetscomponents`, named `"<ModuleName> Details Tab"`.
   **Always add a second tab item to this same componentset**, `component` =
   `ObjectRecordAdministrationTab`, `componentconfig` = `{"name":"LBL_ADMIN_DATA"}` (existing
   generic label, don't mint a new one) — this is the standard "Administrative Data" tab
   (created by/date entered/modified by/date modified) and is expected on every module's
   details view, not something to add only if asked (see e.g. `MaintenancePlans`,
   `ProspectLists`, `ProjectMilestones`, `CompanyCodeAssets`) — sequence it right after the
   main `ObjectRecordDetailsTab` item.
3. Each detail componentsetscomponents row needs a fieldset:
   `sysuifieldsets` + `sysuifieldsetsitems`, named `"<ModuleName> Details View"`, with one
   child fieldset per row: `"<ModuleName> Details View Row <n>"`. **The top-level details
   fieldset must never hold field items directly** — each of its `sysuifieldsetsitems` rows
   has `field`=`NULL` and `fieldset`=`<row sub-fieldset id>`; the actual field items
   (`field`=`<field name>`, `fieldset`=`NULL`) live one level down, inside each row
   sub-fieldset (e.g. `Tasks Details View Main Tab`, whose items all reference
   `Tasks Details View Main Tab Line 1`..`Line 5`). **Each row holds a minimum of 2 fields**,
   grouping fields that don't need the row to themselves — the exception is a field whose own
   control already fills the row width (a `text`/`longtext` textarea, a rich-text/worklog
   widget, a large embedded list/table-style field): that field may be the sole item in its
   row. When in doubt, pair it with another field rather than giving it a lone row.
4. `sysuifieldsetsitems` rows (inside each row sub-fieldset) reference the dictionary fields
   created by the metadata-dictionary-specialist skill. Leave the field's component unset —
   the frontend automaps the field component from the dictionary domain unless a specific
   override is needed.
5. **Never put `assigned_user` (or `assigned_user_name`) in the details fieldset.** The
   `ObjectRecordAdministrationTab` added in item 2 already renders it, together with
   `assigned_orgunit`, `created_by_user` and `modified_by_user`
   (`src/objectcomponents/templates/objectrecordadministrationtab.html`), so adding it to a
   details row only shows the same field twice. The same goes for those other admin fields.
   This doesn't apply to the list view: an `assigned_user` column there is fine.

**Module details view without a sidebar (header + tabbed main)** — when the user says "module
without sidebar," wire two `sysuicomponentmoduleconf` rows instead of the single-componentset
pattern above:
1. `role_id`=`*`, `component`=`ObjectRecordView`, `componentconfig` =
   `{"header":"<id of Default Detail View Header>","main":"<id of DetailView ObjectRecordViewDetail1>"}`.
2. `role_id`=`*`, `component`=`ObjectRecordViewDetail1`, `componentconfig` =
   `{"main":"<id of Default Main Tab Container first Detail then related>"}`.

All three componentsets are generic (`module='*'`, see Reference data) — don't create new
componentsets for them, just reference their ids.

### 2. UI — Adding a new record view tab (e.g. a "Secrets" tab)

When asked to add a new tab to a module's record view (not the Details/Related tabs covered
above, but an extra one like a "Secrets" tab housing `SpiceSecretsPanel`, an "Output" tab, a
custom panel, etc.), follow the pattern of `CompanyCodeAssets` (its "Main Container" +
"Main Container Items" + "Secrets View" componentsets):

1. **Precheck: does the module already have its own tab-container componentset?** Look for a
   `sysuicomponentmoduleconf` row for the module with component `ObjectRecordViewDetail1` (no
   sidebar) or `ObjectRecordViewDetail2and1` (with sidebar) — its `componentconfig.main` is
   the module's own "Main Container" componentset id, which in turn holds a single
   `ObjectTabContainer` item pointing at a "Main Container Items" componentset (the list of
   `ObjectTabContainerItem` tabs). **If this already exists, skip straight to step 3** — do
   not create a second Main Container or Main Container Items componentset; only create the
   new tab's own content componentset and append one `ObjectTabContainerItem` row (next
   `sequence`) to the *existing* Main Container Items componentset, named as the user asked.
2. **If it does not exist yet** (the module still relies on the framework's implicit
   default — a module with only direct `ObjectRecordDetails`/`ObjectRelateContainer`
   `sysuicomponentmoduleconf` rows and no `ObjectRecordView`/`ObjectRecordViewDetail1` rows at
   all still renders Details+Related tabs via a hardcoded fallback), build the whole chain,
   reusing the module's *existing* `ObjectRecordDetails`/`ObjectRelateContainer` rows by
   wiring the two generic tab-content componentsets to them rather than duplicating them:
   - `sysuicomponentsets` `"<ModuleName> Main Container Items"`, with `sysuicomponentsetscomponents`
     rows `component`=`ObjectTabContainerItem`:
     - `{"name":"LBL_DETAILS","componentset":"<id of Default Details tab>"}` — the generic
       tab that renders a bare `ObjectRecordDetails` with no config; it resolves at runtime to
       *this* module's own `ObjectRecordDetails` `sysuicomponentmoduleconf` row, so the
       module's existing details config is picked up automatically — don't reference the
       module's own DetailsTab componentset directly here.
     - `{"name":"LBL_RELATED","componentset":"<id of Default Related Tab>"}` — same idea,
       resolving to the module's own `ObjectRelateContainer` row.
     - one more `ObjectTabContainerItem` per new tab, `componentconfig.componentset` pointing
       at that tab's own content componentset (built in step 3).
   - `sysuicomponentsets` `"<ModuleName> Main Container"`, with a single
     `sysuicomponentsetscomponents` row `component`=`ObjectTabContainer`,
     `componentconfig`=`{"componentset":"<Main Container Items id>"}`.
   - `sysuicomponentmoduleconf` row `component`=`ObjectRecordView`, `role_id`=`*`,
     `componentconfig`=`{"header":"<id of Default Detail View Header>","main":"<id of DetailView ObjectRecordViewDetail1>"}`
     (both generic, same as the no-sidebar pattern above).
   - `sysuicomponentmoduleconf` row `component`=`ObjectRecordViewDetail1`, `role_id`=`*`,
     `componentconfig`=`{"main":"<Main Container id>"}` — this is what actually replaces the
     generic Details+Related-only container with the module's own tab container.
3. The new tab's own content componentset: `sysuicomponentsets` named as the user specifies
   (e.g. `"<ModuleName> Secrets View"`), with one `sysuicomponentsetscomponents` row for
   whatever component the tab should show — e.g. `component`=`SpiceSecretsPanel`,
   `componentconfig`=`[]` for a Secrets tab. Reference this componentset's id from the
   `ObjectTabContainerItem` added in step 1 or step 2.
4. Reuse an existing `syslanguagelabels` key for the tab's `"name"` (e.g. `LBL_SECRETS`) per
   the labels rule above — check before minting a new one.

### 3. UI — List view

1. `sysuicomponentmoduleconf` row for the module, component `ObjectList`.
2. A flat fieldset (`sysuifieldsets`/`sysuifieldsetsitems`) with the fields that should show
   as columns — its id goes in `componentconfig.fieldset`.
3. `componentconfig.actionset` = the id of the generic `ObjectListHeaderActionset` (see
   Reference data).

### 4. Polymorphic parent field

For a one-to-many-polymorphic relationship (built by the metadata-dictionary-specialist
skill), add the relationship's `rhs_relatename` field (`parent_name`) as a
`sysuifieldsetsitems` row to the many-side module's own details fieldset and its list-view
fieldset — same as any other module field, `fieldconfig` = `{"width":1}` for the details row
/ `[]` for the list column. Without this the field exists on the record but is never shown
anywhere by default.

### 5. UI — Related tab subpanels (relationship subpanels)

When a module has a relationship to another module (1:M or N:M) and the related records
should be browsable/linkable from the record's "Related" tab:

1. Each side gets its own `ObjectRelateContainer` wiring in `sysuicomponentmoduleconf`
   (`role_id`=`*`, `componentconfig` = `{"componentset":"<related-tab componentset id>"}`).
   **Check first whether the module already has an `ObjectRelateContainer` row** — most
   modules with any existing relationships already have one related-tab componentset; in that
   case add a new `sysuicomponentsetscomponents` row (next `sequence`) to that *existing*
   componentset instead of creating a second one. Only create a new componentset (+ new
   `ObjectRelateContainer` row) when the module has none yet.
2. Each subpanel is one `sysuicomponentsetscomponents` row, `component` = `ObjectRelatedlistList`,
   with `componentconfig`:
   - `"object"` = the **related** module's plural name (the module of the records being
     listed, not the host module) — e.g. on `CompanyCodeLocations`' related tab,
     `"object":"CompanyCodes"` lists the linked company codes.
   - `"fieldset"` = a flat list-style fieldset (columns for the subpanel) — reuse the target
     module's own `ObjectList` fieldset when one already exists and fits, rather than making a
     new one. For a minimal "just show the name, link to the record" subpanel, reuse the
     generic `just name field` fieldset instead of creating a near-duplicate.
   - `"actionset"` = the subpanel header actions. Reuse the generic actionsets rather than
     creating new ones:
     - `Subpanel select only` — pick an existing record to link. Use this for an N:M
       relationship, where both sides' records already exist independently.
     - `Subpanel new only` — create a brand-new related record. Typical for a 1:M relationship
       where the "many" side only ever exists attached to this parent.
     - `Subpanel default` — both.
   - `"listitemactionset"` = the per-row actions. Reuse the generic `ObjectRelatedListItem`
     actionset unless the user asked for row-specific custom buttons.
   - `"link"` — omit unless the two modules have **more than one** relationship to each
     other; only then pass the specific `lhs_linkname`/`rhs_linkname` to disambiguate which
     relationship this subpanel is for.
3. For an N:M relationship, add one subpanel row per side (one in each module's related-tab
   componentset), each pointing `"object"` at the *other* module.
4. **For a one-to-many-polymorphic relationship, add a subpanel to *every* registered parent
   module** (every module with a row in `sysdictionaryrelationshippolymorphs` for this
   relationship) that lists the many-side module's own records — this is the one case where
   `"object"` is the **many-side module itself**, not the other module, since here the parent
   is the host of the subpanel and the many-side is always the same module regardless of which
   parent it's shown under. Example (`systemdeploymentreleases_parent`, wired into the
   related tabs of its registered parents `Accounts` and `Projects`):
   `{"object":"SystemDeploymentReleases","link":"systemdeploymentreleases","fieldset":"<the many-side module's own list fieldset>","title":"LBL_<MANY_SIDE_MODULE>","actionset":"<id of Subpanel new only>"}`
   - `"link"` is **required** here (not optional like the N:M case above) — set it to the
     polymorphic relationship's own `lhs_linkname`, since a plain object-type match can't
     disambiguate a polymorphic relationship from an ordinary one to the same module.
   - `"title"` = `LBL_<MANY_SIDE_MODULE>` — set explicitly rather than relying on the
     default title derived from `"object"`.
   - `"fieldset"` = the many-side module's own list-view fieldset (the one built in step 3
     above, which by step 4 already includes `parent_name`) — reuse it rather than making a
     subpanel-specific one, unless the user asks for different columns per parent.
   - `"actionset"` = `Subpanel new only` is the natural default — a polymorphic child record
     normally belongs to exactly one parent and is created directly under it, not picked from
     an unrelated existing pool.
   - Reuse each parent's *existing* related-tab componentset (append at the next `sequence`),
     same rule as item 1 above — don't create a second related-tab componentset for a module
     that already has one.

### 6. New frontend component / field / action (only when one was actually built this session)

1. Component: define it under `sysuiobjectrepository` with `object` and `component` both set to
   the component's class name and `module` set to the frontend module id (see its required
   columns in **Table shapes**). Resolve that id via `sysuimodulerepository` (search by name);
   if the frontend module itself is new, create that `sysuimodulerepository` row too.
2. To place it in a componentset: `sysuicomponentsetscomponents` row referencing the
   component name from `sysuiobjectrepository`.
3. New field: same idea but as a `sysuifieldsetsitems` row, plus (if `fieldtype` is
   lowercase/new) a `sysuifieldtypemapping` row.
4. New action button: same idea but `sysuiactionsetitems`; create the `sysuiactionsets`
   first if it doesn't exist yet, then link items to it.

### 7. UI — Adding a panel to an existing details view

When the module already has a details view and the user wants an extra panel (section) in
it — not a new module, not a new tab:

1. Find the module's active `ObjectRecordDetails` row in `sysuicomponentmoduleconf` (and its
   custom counterpart — a custom `role_id='*'` row overrides the global one) and read its
   `componentconfig.componentset`.
2. A panel is one `sysuicomponentsetscomponents` row in that componentset,
   `component`=`ObjectRecordDetailsTab`, `componentconfig` =
   `{"name":"<LBL_ panel title>","fieldset":"<panel fieldset id>"}`. Other optional keys seen
   on real rows: `"collapsed":true`, `"hidelabel":true`, `"requiredmodelstate":"<state>"`.
   Insert it at the `sequence` matching the requested position (after/before an existing
   panel) and shift the following rows' `sequence` if needed. The
   `ObjectRecordAdministrationTab` row always stays last.
3. The panel fieldset follows the same two-level rule as step 1.3: panel fieldset (e.g.
   `"Contacts DetailView Tasks"`) → item `field`=`NULL`, `fieldset`=`<row sub-fieldset id>`,
   `fieldconfig`=`{"width":1}` → row sub-fieldset (`"... Row 1"`) → the field items. A panel
   with a single field is fine (the 2-fields-per-row rule doesn't apply when the panel only has
   one field).
4. Reuse an existing label for the panel title when one fits (e.g. `LBL_TASKS`,
   `LBL_MEMBER`) before minting a new one.

### 8. Field display options in `fieldconfig`

`sysuifieldsetsitems.fieldconfig` can override how a field renders, independent of its
dictionary domain:
- **Multienum as checkboxes** (one checkbox per enum value instead of a multi-select
  dropdown): `{"width":1,"fieldtype":"multienum","displaycheckboxes":true}`.
- `"label":"LBL_..."` overrides the dictionary label for this placement only;
  `"hidelabel":true` hides it.

### 9. UI roles and role-specific views

A UI role decides which modules appear in a user's navigation and can override any module
component config for users working in that role.

1. **Role** — `sysuiroles` (custom: `sysuicustomroles`): `identifier` (short unique code;
   check it isn't taken), `name`, `label` (`LBL_ROLE_<NAME>`, with de/en translations),
   `icon` (e.g. `slds-icon-custom-17`), `systemdefault`=`0`, `portaldefault`=`0`,
   `showsearch`=`1`, `showfavorites`=`1`, `description`, `default_dashboard`/
   `default_dashboardset` (optional). Users get the role through `sysuiuserroles`
   (`user_id`, `sysuirole_id`, `defaultrole`) — normally assigned by an admin in the UI, don't
   insert those unless asked.
2. **Role modules** — `sysuirolemodules` (custom: `sysuicustomrolemodules`): one row per
   navigation module, `sysuirole_id`, `module` (plural module name), `sequence`. Rows with
   `sysuirole_id`=`*` apply to every role. Ask which modules the role should show if not
   given; at minimum the modules the role's views are for.
3. **Role-specific override** — any `sysuicomponentmoduleconf` row with `role_id`=`<role id>`
   instead of `*` replaces the `*` row for the same `module`+`component` while the user works
   in that role. Every component without a role row still falls back to `*`, so only add role
   rows for what actually differs (e.g. a role that overrides only `ObjectRecordDetails`,
   `ObjectList`, `ObjectPageHeaderDetails` and `ObjectRelateContainer` for Accounts).
4. **Role-specific details view with an extra panel** (e.g. "panel X only visible for role
   Y"): don't change the default componentset — create a copy for the role:
   - new `sysuicomponentsets` `"<Module> DetailView <Role>"`;
   - copy every `sysuicomponentsetscomponents` row of the module's current default
     `ObjectRecordDetails` componentset into it with the **same `componentconfig`** — the
     copies keep pointing at the existing panel fieldsets, so later changes to those panels
     apply to the role view too; don't duplicate the fieldsets;
   - add the new panel row (step 7) at the requested position and renumber `sequence`;
   - add a `sysuicomponentmoduleconf` row `role_id`=`<role id>`, `module`=`<Module>`,
     `component`=`ObjectRecordDetails`, `componentconfig`=`{"componentset":"<new id>"}`.
   The copy doesn't follow later changes to the default componentset's panel list (a new
   panel added to the default later must also be added to the role copy) — mention this to
   the user.

### 10. Admin components (`sysuiadmincomponents`)

Whenever an admin component is created or changed, fill its `readme` column (markdown,
shown with the info button of the administration in `AdministrationMain`) in the same SQL as
the component row. Never leave it empty. Write it for the admin, in functional language:
- what the component does, in one or two sentences;
- what has to exist before (users, roles, scheduler jobs, other settings);
- every setting by the label it has on the screen (the en translation of its `LBL_…`), with
  what it controls and a sensible value or default;
- what to know when using it.
Look at an existing admin component with a filled `readme` for the style
(`SELECT id, readme FROM sysuiadmincomponents WHERE readme IS NOT NULL`). Also set `aclaction`,
`version` and `package` on the row (see the project `CLAUDE.md` "Administration APIs" rules
for `aclaction` and `componentconfig.dictionary`), and quote the readme with `''` for
apostrophes in the SQL.

### 11. Stamping

Every created record (every UI table above, plus labels) gets the `package` and `version`
given at the start — no defaults invented (only exception: custom config the user explicitly
asked to create without package/version). **This includes every `sysui*` table**
(`sysuifieldsets`, `sysuifieldsetsitems`, `sysuicomponentsets`, `sysuicomponentsetscomponents`,
`sysuicomponentmoduleconf`, `sysuiactionsets`, `sysuiactionsetitems`, `sysuiadmincomponents`,
`sysuiobjectrepository`) — they all have their own `version`/`package` columns same as the
dictionary tables, and it is easy to silently drop them while focused on the
`componentconfig` JSON. **Before finishing, run one check per table actually touched this
run**, not just the dictionary ones:
```sql
SELECT id, name FROM sysuifieldsets WHERE module='<Module>' AND (version IS NULL OR package IS NULL);
SELECT id FROM sysuifieldsetsitems WHERE fieldset_id IN (SELECT id FROM sysuifieldsets WHERE module='<Module>') AND (version IS NULL OR package IS NULL);
SELECT id, name FROM sysuicomponentsets WHERE module='<Module>' AND (version IS NULL OR package IS NULL);
SELECT id FROM sysuicomponentsetscomponents WHERE id IN (<ids inserted/updated this run>) AND (version IS NULL OR package IS NULL);
SELECT id FROM sysuicomponentmoduleconf WHERE module='<Module>' AND (version IS NULL OR package IS NULL);
SELECT id, component FROM sysuiobjectrepository WHERE package = '<package>' AND (version IS NULL OR version = '');
SELECT id, object, component FROM sysuiobjectrepository WHERE package = '<package>' AND (object IS NULL OR object = '' OR component IS NULL OR object != component OR module IS NULL OR module NOT IN (SELECT id FROM sysuimodulerepository));
```
Model validation rows (step 13) have no `version`/`package` columns and are not checked.
A row added into an *existing* componentset belonging to another module (e.g. a subpanel item
added to a parent module's related tab) won't be caught by a `module='<Module>'` filter —
check those by their own `id`s instead, as in the `sysuicomponentsetscomponents` query above.

### 12. Full cache reset

After all SQL for the run has been executed — including UI-only SQL (componentsets,
fieldsets, actionsets, `sysuicomponentmoduleconf`, labels/translations) that never goes
through `/dictionary/repair` at all — reset the full cache so nothing served from it is
stale. Preferred: call `DELETE /system/cache` (admin-only route, `AdminController::resetCache`).
If running in-process via PHP instead (mirrors what that route does; `<repository root>` = the
folder that holds `api/`):

```php
chdir('<repository root>/api'); require_once 'vendor/autoload.php';
use SpiceCRM\includes\SpiceCache\SpiceCache;
use SpiceCRM\includes\SpiceDictionary\SpiceDictionary;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
DBManagerFactory::setDBConfig();
SpiceCache::instance()->resetFull();
SpiceDictionary::getInstance()->clearSessionCache();
```

### 13. Model validation rules (show, hide, require fields)

To show or hide fields depending on another field's value (e.g. the interval fields or the cron
field depending on a schedule type), use model validation rules, not a custom component. They
are evaluated in the frontend model (`model.service.ts` `executeValidationAction()`) in every
view of the module — details view, edit dialog and list rows.

- `sysuimodelvalidations`: `name`, `module` (plural), `onevents` = `initialize,change`,
  `active` = `1`, `logicoperator` = `and`, `priority` = `0`, `deleted` = `0`
- `sysuimodelvalidationconditions`: `sysuimodelvalidation_id`, `fieldname`, `comparator`
  (`equal`, `unequal`, `empty`, `nempty`, `less`, `lessequal`, `greaterequal`), `valuations`
  (the compared value, e.g. the enum value), `onchange` = `NULL`, `deleted` = `0`
- `sysuimodelvalidationactions`: `sysuimodelvalidation_id`, `fieldname`, `action` (`hide`,
  `show`, `require`, `readonly`, `set_value`, `set_stati`, …), `params` (`1`/`0` for the
  boolean actions), `priority` = `0`, `deleted` = `0`

**A rule has no else**: an action set by a matching rule is never released when the condition
stops matching. Always add the mirror rule with the opposite condition and the opposite
`params` — e.g. rule "measurement settings shown" (`step_type` `equal` `measurement` → `hide`
`0` on `unit`, `min_value`, `max_value`) plus rule "measurement settings hidden" (`step_type`
`unequal` `measurement` → `hide` `1` on the same fields).

These three tables have **no `version`/`package` columns**: the rows can't be stamped and are
left out of the stamping check (step 11); list them in the run's SQL file like every other row.

### 14. Copy rules for records created from a related list

`NEWRELATED` (the "New" button of an `ObjectRelatedlistList`) fills the new record only through
`sysuicopyrules` rows from the host module to the related module — the link alone does not set
the foreign key. When the many side has a **required** foreign key (e.g.
`MaintenancePlanSteps.maintenanceplan_id`), the dialog otherwise refuses to save with "Input
Required!" on the relate field. Add one row per field: `frommodule` = host module (plural),
`fromfield`, `tomodule` = related module (plural), `tofield`, `fixedvalue` = `NULL`,
`calculatedvalue` = `NULL`, `params` = `NULL`, `version`, `package` — at least `id` →
`<fk>_id` and `name` → the relate field (e.g. `maintenanceplan_name`), so the dialog shows the
parent. For a polymorphic parent copy `id` → `parent_id`, `name` → `parent_name` and a
`fixedvalue` = the host module on `parent_type`. Check the existing rules first:
`SELECT * FROM sysuicopyrules WHERE frommodule = '<Host>' AND tomodule = '<Related>'`.

## Output

Every INSERT/UPDATE statement written during the run — labels/translations and all `sysui*`
UI wiring (plus any dictionary SQL from the sibling skill), in the order they were executed —
must be collected verbatim into a single SQL file and handed to the user at the end. Don't
paraphrase or summarize them; the file must be a complete, re-runnable script (e.g. against a
different environment) of exactly what was run here. Then tell the user which Change Request
this SQL should be attached to for deployment (per the project `CLAUDE.md` "Deploying
component configuration SQL" convention — verify package/version, attach to a Change Request;
through your team's change-request skill when one is installed).

Write that SQL file (e.g. `metadata.sql`) into the session's folder under `DevUtils/` — the
folder is git-ignored, so the file is not committed.

