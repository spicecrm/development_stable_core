---
name: metadata-dictionary-specialist
description: Create or edit the SpiceCRM data-model metadata — dictionary definitions, dictionary items (fields), domains/enums, indexes, templates, sysmodules rows and relationships (1:M, N:M, polymorphic) — and repair the physical table from it. Use whenever the user asks to add a new module's data model, add/change/remove fields on a module, create a domain or enum, add an index, or wire up a relationship between modules.
---

# Metadata Dictionary Specialist

Creates and edits the DB-level data model SpiceCRM needs for a module: `sysdictionary*`
definitions/items/indexes/relationships, `sysdomain*` domains, the `sysmodules` row, and the
physical table generated from them via dictionary repair. UI wiring (details/list views,
tabs, subpanels, components) is the **metadata-module-specialist** skill's job, not this one.

> Sibling skill: **metadata-module-specialist**. If the task also needs the other half (a new
> module needs both its data model *and* its views), run both — dictionary first, then views.

## Self-extension

This skill is expected to grow. Whenever a task requires creating a kind of metadata this
file doesn't already document — a table/pattern not covered below, a new naming convention,
a relationship shape, a template lookup, etc. — figure out the correct approach (inspect the
schema, find comparable existing rows, ask the user if genuinely ambiguous), then:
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
**for reads/inspection only** — to check existing rows, existing domains, existing ids, and
to verify what the repair actually produced. When no client is installed on the host but the
app runs in a container, run the client inside that container (`docker exec -i <container>
mysql …`).

**Never `CREATE TABLE`/`ALTER TABLE` the actual data table by hand.** The dictionary
metadata rows (`sysdictionarydefinitions`/`sysdictionaryitems`/`sysdictionaryindexes`/etc.)
are the source of truth; the physical table is generated from them by calling the backend's
dictionary repair endpoint: `PUT /dictionary/repair`. Insert/update the dictionary metadata
rows first, then call that endpoint, then re-inspect the DB (`DESCRIBE <table>`,
`SHOW CREATE TABLE <table>`, indexes) to confirm the physical table now matches what was
defined. If it doesn't, fix the metadata rows and repair again — don't patch the table
directly.

**Global tables by default, custom tables only when explicitly asked.** Always write to the
plain global `sys*` tables covered in this file — unless the user explicitly asks for custom
config, then write the same rows to the `syscustom*` counterparts instead (identical column
shape, `custom` inserted after `sys`): `syscustomdictionarydefinitions`,
`syscustomdictionaryitems`, `syscustomdictionaryindexes`, `syscustomdictionaryindexitems`,
`syscustomdictionaryrelationships`, `syscustomdictionaryrelationshippolymorphs`,
`syscustomdomaindefinitions`, `syscustomdomainfields`, `syscustomdomainfieldvalidations`,
`syscustomdomainfieldvalidationvalues`, `syscustommodules`; labels go to
`syslanguagecustomlabels` / `syslanguagecustomtranslations`. Don't mix layers within one
feature. A custom item may still reference global rows (a global domain such as `guid`, or a
global dictionary definition such as `Contact`). The dictionary repair reads both layers, so
the repair step is the same either way. When the user asks for custom config "without
package/version", leave `version`/`package` `NULL` and skip the stamping check (step 4) for
those rows.

## Required inputs — ask if not given

Before scaffolding, confirm with the user (don't guess, don't leave silently blank):
- **package** and **version** to stamp on every created record
- module name, and its fields (name, type/dictionary-domain hint, enum values if any)
- any related modules and the relationship cardinality (1:M or N:M)
- id generation: dictionary/domain/relationship/uiconfig ids are GUIDs — generate them
  lowercase (e.g. `uuidgen | tr '[:upper:]' '[:lower:]'`), matching the format of existing
  rows in the target table, unless the schema autoincrements

## Naming and labels

- **Module names are always camelCase** (e.g. `SecretsVault`/`SecretsVaults`, never
  `secretsVault` or `secrets_vault`) — but which of singular/plural to use where is not
  interchangeable: `sysdictionarydefinitions.name` (and `sysmodules.bean`) is **singular**
  (`CompanyCodeAsset`), while every UI-facing table (`sysmodules.module`,
  `sysuicomponentmoduleconf.module`, `sysuifieldsets.module`, `sysuicomponentsets.module`, the
  `"object"` key in `ObjectRelatedlistList`-style `componentconfig`) uses the **plural** form
  (`CompanyCodeAssets`). Verify both forms against a real row before writing either.
- Anything user-facing (a dictionary item's `label`, a fieldset/componentset/actionset title
  shown in the UI, etc.) must go through the label system, never a hardcoded string:
  1. Check `syslanguagelabels` for an existing label that already fits — reuse it before
     creating a new one.
  2. If none fits, create the `syslanguagelabels` row (the label key, e.g. `LBL_SECRET_NAME`).
  3. Add both an English and a German row in `syslanguagetranslations` for it.
  4. Reference the label **key** (not the translated text) in the field that needs it — e.g.
     `sysdictionaryitems.label` = the `syslanguagelabels` key, and likewise for any other
     `label`-type column created during this workflow (componentset/fieldset/actionset
     titles, module display name, etc.).

## Reference data

**Never write a GUID from memory or from this file into SQL.** Every id below is resolved by
its stable name with the lookup given, in the target database, at the time of the run. Use
subselects in the generated SQL where possible (e.g.
`(SELECT id FROM sysdomaindefinitions WHERE name = 'guid')`), so the script stays correct on
any installation; otherwise look the id up first and write the result.

**Constants**
| Thing | Value |
|---|---|
| `sysdictionaryindexes.indextype` allowed values | `primary`, `unique`, `index` |
| `sysdictionarydefinitions.status` (`sysdictionaryitems`/`sysdictionaryindexes` share the same code) | `a` = active, `i` = inactive, `d` = deleted |
| `sysdictionarydefinitions.sysdictionary_type` (for a business module) | `module` |
| `sysdictionarydefinitions.sysdictionary_contenttype` common values | `masterdata`, `transactionaldata`, `config`, `local_config`, `custom_config`, `logs` |
| `sysdictionaryrelationships.relationship_type` common values | `one-to-many`, `many-to-one`, `many-to-many`, `many-to-many-self`, `many-to-many-bean` |
| `syslanguagetranslations.syslanguage` | confirm the codes with `SELECT DISTINCT syslanguage FROM syslanguagetranslations` (e.g. `en_us`, `de_DE`) |

**Common domains** — `SELECT id FROM sysdomaindefinitions WHERE name = '<name>'`. Reuse these
before creating a new domain:

| name | fieldtype | use for |
|---|---|---|
| `guid` | varchar | ids and foreign keys |
| `name` | varchar | a dictionary item literally named `name` — always this domain, never a generic or table-specific varchar domain such as `varchar100`/`varchar255`, even one that already exists and is only slightly different |
| `date` | date | |
| `datetime` | datetime | |
| `bool` | bool | |
| `int` | int | |
| `double` | double | |
| `currency` | currency | |
| `text` | text | |
| `longtext` | text | |
| `email_address` | email | |
| `url` | varchar | |
| `password` | varchar | |
| `phone number` | varchar | |
| `translatable_varchar` | varchar | |
| `json` | json | |
| `varchar255` | varchar | unstructured short text with no narrower meaning |
| `sysmodule` | moduleenum | a column that stores a module name (e.g. `parent_type`) |

If nothing above fits a field's real-world meaning (an OAuth token, an external-system id,
etc.), create a new `sysdomaindefinitions` row + `sysdomainfields` row(s) rather than forcing
it into a generic domain — see workflow step 1.

**Dictionary templates** — `SELECT id FROM sysdictionarydefinitions WHERE sysdictionary_type = 'template' AND name = '<name>'`:

| name | applied |
|---|---|
| `default module` | always, on every module |
| `assignable` | always, on every module |
| `default name,description` | when the module has both a `name` and a `description` field |

The shared primary key item of `default module` (the "id" item referenced by primary indexes
and relationships):
```sql
SELECT i.id FROM sysdictionaryitems i
JOIN sysdictionarydefinitions d ON d.id = i.sysdictionarydefinition_id
WHERE d.sysdictionary_type = 'template' AND d.name = 'default module' AND i.name = 'id';
```

**Table shapes** (columns beyond `id`/`version`/`package`, confirm with `DESCRIBE` if in doubt):
- `sysdictionarydefinitions`: `name`, `tablename`, `tabletype`, `audited`, `sysdictionary_type`, `sysdictionary_contenttype`, `aclaction`, `description`, `status`
- `sysdictionaryitems`: `name`, `sysdictionarydefinition_id`, `sysdictionary_ref_id`, `sysdomaindefinition_id`, `label`, `labelinputhelper`, `non_db`, `exclude_from_audited`, `required`, `unified_search`, `default_value`, `sequence`, `description`, `status`, `internal_only`, `duplicate_merge`, `is_sensitive`
- `sysdictionaryindexes`: `name`, `sysdictionarydefinition_id`, `indextype`, `description`, `status`
- `sysdictionaryindexitems`: `sysdictionaryindex_id`, `sysdictionaryitem_id`, `sysdictionaryforeigndefinition_id`, `sysdictionaryforeignitem_id`, `sequence`, `description`, `status`
- `sysdictionaryrelationships`: `name`, `relationship_type`, `relationship_name`, `lhs_sysdictionarydefinition_id`, `lhs_sysdictionaryitem_id`, `lhs_linkname`, `lhs_linklabel`, `lhs_linkdefault`, `rhs_sysdictionarydefinition_id`, `rhs_sysdictionaryitem_id`, `rhs_linkname`, `rhs_linklabel`, `rhs_linkdefault`, `rhs_relatename`/`rhs_relatelabel` (the relate field on the M side, e.g. `account_name`), `rhs_sortfield` (the **id** of the M-side item the link is sorted by, not its name) + `rhs_sortdirection` (`asc`/`desc`), plus `join_sysdictionarydefinition_id`/`join_lhs_sysdictionaryitem_id`/`join_rhs_sysdictionaryitem_id` for N:M, `status`, `description`
- `sysdomaindefinitions`: `name`, `fieldtype`, `description`, `status`, `handlerclass`
- `sysdomainfields`: `name`, `sequence`, `dbtype`, `fieldtype`, `len`, `required`, `sysdomaindefinition_id`, `sysdomainfieldvalidation_id`, `exclude_from_index`, `defaultvalue`, `description`, `status`, `label`
- `sysdomainfieldvalidations`: `name`, `validation_type`, `validation_parameters`, `operator`, `order_by`, `sort_flag`, `description`, `status`, `deleted`
- `sysdomainfieldvalidationvalues`: `sysdomainfieldvalidation_id`, `valuetype`, `enumvalue`, `sequence`, `label`, `description`, `status`, `deleted`, `icon`, `color`
- `sysmodules`: `module`, `module_label`, `singular_label`, `singular`, `icon`, `bean`, `beanfile`, `beantable`, `sysdictionarydefinition_id`, `actionset`, `visible`, `visibleaclaction`, `track`, `favorites`, `duplicatecheck`, `tagging`, `workflow`, `reassignable`, `acl`
- `syslanguagelabels`: `name` (the label key, e.g. `LBL_SECRET_NAME`) — no translation text here
- `syslanguagetranslations`: `syslanguagelabel_id`, `syslanguage`, `translation_default`, `translation_short`, `translation_long`

## Workflow

### 1. Dictionary (data model)

1. `sysdictionarydefinitions` — one row per module (`sysdictionary_type` = `module`,
   `sysdictionary_contenttype` = `masterdata` or `transactionaldata` as appropriate,
   `tablename` = lowercase plural/snake table name, `status` = `a`).
2. **`sysmodules` — one companion row per module, always required alongside the dictionary
   definition.** This is where module-level flags live — it's a different table from
   `sysdictionarydefinitions`, don't conflate them. Columns: `module`
   (the camelCase module name), `module_label`/`singular_label` (label keys, e.g.
   `LBL_SECRETSVAULT`/`LBL_SECRETSVAULT_SINGULAR`), `singular` (singular module name, if the
   frontend needs it), `icon`, `bean`/`beanfile`/`beantable` (backend bean class mapping —
   ask the user or infer from the module name/convention if not given), `sysdictionarydefinition_id`
   (FK back to step 1's row), `actionset` (optional module-level default actionset id),
   `version`/`package`. Flags to set from what the user tells you about the module's
   behavior — **map plain-English requirements to these columns, don't ask the user to name
   the column**:
   - "not visible" / "hidden from navigation" → `visible = 0` (default `1` otherwise; pairs
     with `visibleaclaction` if visibility should also depend on an ACL action).
   - "not trackable" / "don't track" → `track = 0` (default `1` otherwise — enables the
     built-in edit-tracking/audit UI for the module, distinct from
     `sysdictionarydefinitions.audited`/`sysdictionaryitems.exclude_from_audited`, which
     control field-level audit-log capture; both may need setting together if the user means
     "don't audit this module at all").
   - "no favorites" → `favorites = 0`. "no duplicate check" → `duplicatecheck = 0`. "no
     tagging" → `tagging = 0`. "no workflow" → `workflow = 0`. "not reassignable" →
     `reassignable = 0`. "no ACL" / "not ACL controlled" → `acl = 0`.
3. **The `default module` dictionary template is always applied — not optional, never asked
   about.** Applying it means **one** `sysdictionaryitems` reference row on the new module
   (`sysdictionary_ref_id` = the template's definition id, `sysdomaindefinition_id` = `NULL`,
   `internal_only` = `1`, `name` = `'default module'`) — do **not** copy the template's fields
   individually; the dictionary/repair layer
   (`SpiceDictionaryDefinition::getItems()`/`::getItemsDefinitionsAndIndexes()`) resolves
   `sysdictionary_ref_id` at read time and expands it into the template's actual fields
   (`id`, `deleted`, `created_by`, `modified_user_id`, `date_entered`, `date_modified`,
   `date_indexed`, `tags`, `summary_text` at the time of writing). Check the current list with
   `SELECT name FROM sysdictionaryitems WHERE sysdictionarydefinition_id = <template id>` when
   it matters.
4. **The `assignable` template is always applied to every module's data model** — not
   optional, never asked about, same single-reference-row mechanism as `default module`.
   It expands to `assigned_user_id` (guid, `LBL_ASSIGNED_USER_ID`) + `assigned_user_name`
   (linked domain, `LBL_ASSIGNED_TO`).
5. **Other dictionary templates apply the same single-reference-row way whenever the user's
   field list implies them** — check for a match before hand-rolling those fields
   individually:
   - The module has a `name` **and** `description` field → apply `default name,description`.
     If the user only wants `name` (no `description`), skip the template and add `name` as its
     own item instead (domain `name`) so you don't introduce an unrequested column.
   - Other `sysdictionary_type='template'` rows exist for other common shapes (translatable
     name/description, richtext variants, address, orgassignable, company, person basic,
     phone numbers, online meeting, join table, syslog fields, etc.) —
     `SELECT id,name FROM sysdictionarydefinitions WHERE sysdictionary_type='template'` and
     match by name/purpose before assuming one doesn't exist.
6. `sysdictionaryitems` — one row per module-specific DB field beyond any templates applied
   above. For each field, first check whether its *value* has a specific meaning or format
   beyond "any string/text of some length" — a URL, an email address, a phone number, a color,
   a currency amount, etc. — and if so, use the domain built for that specific purpose (e.g.
   `url`, `email_address`) rather than defaulting to a generic `varchar255`/`text` domain — a
   generic domain is the right choice only when the field really is unstructured freeform text
   with no narrower meaning (a name, a description, an opaque id/token/secret). Use a domain
   from the reference table above when one fits; only look up or create a new domain when none
   does (including `sysdomainfieldvalidations`/`sysdomainfieldvalidationvalues` for enums, see
   section 3). `sysdomainfields.required` on the field's domain decides whether the item's own
   `required` flag has any say (`SpiceDictionaryDomainField::getDefinition()`): domain
   `required=1` forces the column `NOT NULL` regardless of the item; domain `required=2` forces
   it nullable regardless of the item; domain `required=0` (most generic domains, e.g.
   `varchar255`/`password`) defers to the item's own `sysdictionaryitems.required` — `1` there
   makes the column `NOT NULL`, `0` leaves it nullable. Set the item's `required` to match what
   the user actually wants. When repairing in-process (see step 9), a partial cache reload can
   make this look like a no-op — always do a full `SpiceCache::instance()->resetFull()` before
   trusting the result.
7. `sysdictionaryindexes` / `sysdictionaryindexitems` — always create the primary key index
   (`indextype` = `primary`, referencing the `default module` template's shared "id" item, see
   Reference data). Add a secondary index (`indextype` = `index`) for any field that will
   realistically appear in a WHERE clause (foreign keys, lookup/search fields, status/enum
   filters).
8. Relationships — if the module relates to another module:
   - 1:M — one `sysdictionaryrelationships` row. **lhs = the "1" side, rhs = the "M" side**
     (e.g. `accounts_opportunities`: `lhs` = Account/the "1", `rhs` = Opportunity/the "M").
     `rhs_sysdictionaryitem_id` points at the FK column living on the "M" side's table (e.g.
     `Opportunity.account_id`) — so the M-side module needs that FK field already created as a
     `sysdictionaryitems` row (domain `guid`) before the relationship row references it.
     `lhs_linkname` is the collection name as seen from the "1" side (plural, e.g.
     `opportunities`); `rhs_linkname` is the name as seen from the "M" side back to its parent
     (e.g. `accounts`). Give both sides a `LBL_...` link label per the labels rule.
     `relationship_type` does not reliably indicate which side is which — the same lhs=1/rhs=M
     shape is stored under both values (`accounts_opportunities` uses `one-to-many`,
     `salesdocs_accountsir` uses `many-to-one`) — treat it as a descriptive/legacy label, not
     something to derive lhs/rhs from; default to `many-to-one` (the more common value) unless
     matching an existing relationship's own convention. If the new module is the "many" side
     of relationships to two independent "one" parents (e.g. "module Foos, m is Foos, links to
     Bar and Baz" — many Foos per Bar *and* many Foos per Baz, two separate relationships), add
     two FK fields on the new module (domain `guid`, `required=0` since a Foo need not belong to
     both), one secondary index per FK, and two `sysdictionaryrelationships` rows — don't touch
     the parent modules' own dictionaries, the FK lives entirely on the "many" side.
   - N:M — a `sysdictionaryrelationships` row (`relationship_type` = `many-to-many`) plus a
     join-table dictionary (its own `sysdictionarydefinitions`/`sysdictionaryitems`/indexes
     for the join table, referenced via `join_sysdictionarydefinition_id` and the two
     `join_*_sysdictionaryitem_id` columns). **`lhs_sysdictionaryitem_id` and
     `rhs_sysdictionaryitem_id` must each be that side's own "id" item** (the `default module`
     template's shared "id" item for a module using that template, as in
     `companycodes_companycodelocations`) — not `NULL`. Leaving them `NULL` reads as a valid row
     and passes `repair()`, but `M2MRelationship::buildLinkFields()` passes them straight into
     `SpiceDictionary::getFieldByDefinitionNameAndItemId(string $definitionName, string
     $itemId)` without a null check, so the relationship throws a `TypeError` ("Argument #2
     ($itemId) must be of type string, null given") the first time its link fields are built
     (e.g. on login/metadata load) instead of at insert time — `lhs`/`rhs` here are each
     side's own module id item, not the join table's.
   - **One-to-many polymorphic** (the "many" side can belong to *any* module, not one fixed
     parent — e.g. "the parent is a sysmodule/type, not a specific module") —
     `relationship_type` = `one-to-many-polymorph`, and **both `lhs_sysdictionarydefinition_id`
     and `lhs_sysdictionaryitem_id` are `NULL`** (e.g. `projectactivities_parent`: there is no
     fixed "1" side to reference). On the "many" side, add **two** `sysdictionaryitems` —
     `parent_id` (domain `guid`) and `parent_type` (domain `sysmodule` — stores the module name
     the parent record belongs to) — instead of one FK column per possible parent. The
     relationship row: `lhs_linkname`/`lhs_linklabel` = the many-side's own plural name/label
     (e.g. `secrets`/`LBL_SECRETS`); `rhs_sysdictionarydefinition_id` = the many-side's own def
     id; `rhs_sysdictionaryitem_id` = the `parent_id` item's id; `rhs_linkname`/`rhs_linklabel`
     = `NULL` (varies per actual parent type, not fixed); `rhs_relatename`/`rhs_relatelabel` =
     `parent_name`/`LBL_PARENT` (generic, reuse — don't mint a new label);
     **`relationship_role_column` = the `parent_type` item's id** — the discriminator column
     that holds which module a given row's parent actually is (as in
     `projectactivities_parent`). Easy to miss since it's not adjacent to the other
     `rhs_*`/`lhs_*` columns in the table. No secondary index on `parent_id`/`parent_type` by
     default — the existing polymorphic-parent fields aren't indexed either. **The
     `sysdictionaryrelationships` row alone does not make any module a valid parent** — it only
     defines the polymorphic link's shape. For each concrete module that should actually be
     usable as a parent (the ones named when the user asked for the relationship, e.g. "links
     to Bar and Baz"), add one row to `sysdictionaryrelationshippolymorphs`: `relationship_id`
     = the polymorphic relationship's id; `relationship_name` = a unique name per parent (e.g.
     `<parentplural>_<manyplural>_parent`); `lhs_sysdictionarydefinition_id` = that specific
     parent's def id; `lhs_sysdictionaryitem_id` = that parent's own "id" item (the
     `default module` template's shared "id" item, unless the parent module has its own
     distinct id item); `rhs_link_name`/`rhs_link_label` = the singular name/label for the
     reverse link back to this specific parent (e.g. `companycodeasset`/`LBL_ASSET`). Skip a
     parent module and it simply can't be picked as a parent for this relationship. The
     `parent_name` UI wiring is covered by the metadata-module-specialist skill.
9. **Do not `CREATE TABLE`/`ALTER TABLE` the physical table by hand.** After the metadata
   rows above are written, call the backend's `PUT /dictionary/repair` endpoint — it
   creates/alters the actual DB table(s) and indexes from the metadata just inserted. For one
   definition use `PUT /dictionary/repair/definition/{id}`: without parameters it only
   returns the SQL it would run (check it first), with `?execute=1` it runs it. Pass exactly
   `1`: the controller compares `execute == 1`, so `execute=true` is silently ignored — the
   call answers `"sqlerror": null` and changes nothing. A second preview that returns an
   empty `sql` confirms the table is in sync. Flush the cache (Redis port of the cache, not
   the sessions) before the repair, so it reads the new rows. If
   repairing in-process via PHP instead of through that HTTP route (e.g. no dev server running
   to authenticate against), reset the **whole** SpiceCache first —
   `SpiceCache::instance()->resetFull()` — not just the handful of dictionary singletons you
   can think of; a partial reload (e.g. calling `reloadItems()` on
   `SpiceDictionaryDefinitions`/`Items`/`Indexes`/`Relationships` and
   `SpiceModules::loadModules(true)` individually) can still leave a stale cache elsewhere and
   silently produce a wrong repair (e.g. whether `required=1` fields come back `NOT NULL`, see
   step 6). Then `(new SpiceDictionaryDefinition($id))->repair(true)`. A reusable script, run
   with the definition id as argument (`<repository root>` = the folder that holds `api/`):
   ```php
   chdir('<repository root>/api'); require_once 'vendor/autoload.php';
   use SpiceCRM\includes\SpiceCache\SpiceCache;
   use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
   use SpiceCRM\includes\SpiceDictionary\SpiceDictionaryDefinition;
   DBManagerFactory::setDBConfig();
   SpiceCache::instance()->resetFull();
   $sql = (new SpiceDictionaryDefinition($argv[1]))->repair(true);
   echo "SQL RUN:\n{$sql}\n";
   ```
   A pile of `Undefined array key`/`Undefined property` warnings from legacy vardef-merge code
   paths is normal and non-fatal for a module with no legacy static vardefs file — confirm
   success by re-querying the physical table, not by the absence of warnings. Then verify by
   inspecting the DB directly (`DESCRIBE`/`SHOW CREATE TABLE`, `SHOW INDEX`) — confirm every
   field, the primary key, secondary indexes, and (for N:M) the join table all landed as
   expected before moving on to the UI steps. If something's off, fix the metadata rows and
   repair again — never patch the generated table directly.

   For a polymorphic relationship, the many-side's `parent_name` field also has to be shown
   in its details and list fieldsets, and a subpanel added to each registered parent — hand
   that part to the **metadata-module-specialist** skill.

### 2. Adding a field to an existing module

When the module already exists (e.g. a new field on Contacts/Accounts) — none of step 1's
module scaffolding (definition, `sysmodules`, templates, primary index) applies:

1. Look up the module's existing definition id:
   `SELECT id, name, tablename FROM sysdictionarydefinitions WHERE name='<Singular>'` (also
   check `syscustomdictionarydefinitions`). E.g. `Contact` → `contacts`, `Account` →
   `accounts`.
2. Check the field name is free in both `sysdictionaryitems` and `syscustomdictionaryitems`
   for that definition, and that no physical column with that name exists
   (`SHOW COLUMNS FROM <table> LIKE '<name>'`).
3. Insert one `sysdictionaryitems` row (or `syscustomdictionaryitems` when custom was asked
   for) with `sysdictionarydefinition_id` = that existing definition id, the domain id, the
   label key, `status`=`a`, `required`=`0` unless asked, `non_db`=`0`.
4. **Dry-run the repair first.** On an existing table, `repair()` diffs the whole table, so
   its SQL can contain changes to *other* columns than the one just added (often harmless
   `modify COLUMN` statements that keep the same type, but not always). Run
   `(new SpiceDictionaryDefinition($id))->repair(false)` (returns the SQL without executing),
   check every statement against `SHOW FULL COLUMNS`, and only run `repair(true)` once all
   extra statements are confirmed harmless. If an extra statement would shrink a column, drop
   one, or change a type with data in it, stop and ask the user before executing.
5. Verify with `SHOW COLUMNS FROM <table> LIKE '<name>'`.

### 3. Enum / multienum domain

A new enum or multienum (checkbox multi-select) field needs its own domain chain. Insert in
this order:

1. `sysdomaindefinitions`: `name`=`<field>_dom`, `fieldtype`=`enum` or `multienum`,
   `status`=`a`.
2. `sysdomainfieldvalidations`: `name`=`<field>_dom` (same as the domain),
   `validation_type`=`options` (the value nearly every validation uses, all new ones included;
   check with `SELECT validation_type, count(*) FROM sysdomainfieldvalidations GROUP BY
   validation_type`), `order_by`=`sequence`, `sort_flag`=`asc`, `status`=`a`, `deleted`=`0`.
   Before creating a new validation, look for an existing one with exactly the needed values
   (e.g. a generic internal/external list) and point the new domain field at it instead.
3. `sysdomainfields`: exactly one row, `name`=`{sysdictionaryitems.name}` (literal
   placeholder — the column gets the dictionary item's name), `sequence`=`0`,
   `fieldtype`=`enum`/`multienum`, `dbtype` + `len` = the physical column (multienum stores
   the selected values as one string, e.g. `^a^,^b^`: `varchar`/`255` is enough for a few
   short values, `text`/`NULL` for many/long ones; ask if unsure), `required`=`0`,
   `sysdomaindefinition_id` = step 1, `sysdomainfieldvalidation_id` = step 2,
   `exclude_from_index`=`0`, `status`=`a`.
4. `sysdomainfieldvalidationvalues`: one row per value, `sysdomainfieldvalidation_id` =
   step 2, `valuetype`=`string`, `enumvalue` = the stored value (lowercase, `_`-separated, no
   umlauts — e.g. `gold_partner`), `sequence` = display order from `0`, `label` = a label key
   with de/en translations, `status`=`a`, `deleted`=`0`. Check whether a label already exists
   for the value before creating one.
5. The dictionary item then points `sysdomaindefinition_id` at step 1's id.

All of these go to their `syscustom*` counterparts when custom was asked for. To show a
multienum as checkboxes in a details view, see the metadata-module-specialist skill's
`fieldconfig` step (`"displaycheckboxes":true`).

### 4. Stamping

Every created record (dictionary, items, domain, domain fields/validations, index, index
items, relationship, polymorph rows, `sysmodules`) gets the `package` and `version` given at
the start — no defaults invented silently. The only exception is custom config the user
explicitly asked to create without package/version. Before finishing:
```sql
SELECT id, name FROM sysdictionarydefinitions WHERE id IN (<ids>) AND (version IS NULL OR package IS NULL);
SELECT id, name FROM sysdictionaryitems WHERE sysdictionarydefinition_id IN (<ids>) AND (version IS NULL OR package IS NULL);
SELECT id, name FROM sysdictionaryindexes WHERE sysdictionarydefinition_id IN (<ids>) AND (version IS NULL OR package IS NULL);
SELECT id, name FROM sysdictionaryrelationships WHERE id IN (<ids>) AND (version IS NULL OR package IS NULL);
SELECT id, module FROM sysmodules WHERE module='<Module>' AND (version IS NULL OR package IS NULL);
```

### 5. Full cache reset

After all SQL for the run has been executed (including labels/translations, which never go
through `/dictionary/repair`) — reset the full cache so nothing served from it is stale.
Preferred: call `DELETE /system/cache` (admin-only route, `AdminController::resetCache`).
If running in-process via PHP instead (mirrors what that route does):

```php
chdir('<repository root>/api'); require_once 'vendor/autoload.php';
use SpiceCRM\includes\SpiceCache\SpiceCache;
use SpiceCRM\includes\SpiceDictionary\SpiceDictionary;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
DBManagerFactory::setDBConfig();
SpiceCache::instance()->resetFull();
SpiceDictionary::getInstance()->clearSessionCache();
```

## Output

Every INSERT/UPDATE statement written during the run — dictionary, domains, indexes,
relationships, labels/translations, and all `sysui*` UI wiring, in the order they were
executed — must be collected verbatim into a single SQL file and handed to the user at the
end. Don't paraphrase or summarize them; the file must be a complete, re-runnable script
(e.g. against a different environment) of exactly what was run here. Then tell the user which
Change Request this SQL should be attached to for deployment (per the project `CLAUDE.md`
"Deploying component configuration SQL" convention — verify package/version, attach to a
Change Request, through your team's change-request skill when one is installed).

Write that SQL file (e.g. `metadata.sql`) into the session's folder under `DevUtils/` — the
folder is git-ignored, so the file is not committed.

