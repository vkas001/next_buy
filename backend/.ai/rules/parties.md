---
paths:
  - 'packages/modules/parties/**'
---

# Parties

## Party identity is derived from the linked ledger account — there is no party_profiles.name
`party_profiles` has NO `name` column. A party's display name is derived in `PartyProfile::getDisplayNameAttribute()` by falling through `account.print_name -> account.name -> account.alias -> contact_person -> "Party #{id}"`. Both the web zod schema (`packages/modules/parties/src/validation/party.ts`) and the mobile form still send a `name` field; Laravel's `validate()` drops it because `PartyProfileController::rules()` has no such rule, so the value is silently lost. Any 'Name' input on a party form is cosmetic until this is decided — do not add a name column without agreeing on the schema change (see unsolved.md §16a).
