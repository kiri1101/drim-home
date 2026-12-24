# Notes: app/rules

## `app/Rules/NeighbourhoodReference.php`

**`NeighbourhoodReference`**

The uuid of a live neighbourhood in the reviewed list (#167).

Agents pick their areas from that list. A city, a country, a neighbourhood
an admin removed, or a uuid nobody issued is refused; a place the list
lacks belongs in `zone_proposals` instead.

**`$exists = is_string($value) && Str::isUuid($value) && Location::query()`**

Checked first: PostgreSQL rejects a malformed value for a uuid column
with an error, not an empty result.
