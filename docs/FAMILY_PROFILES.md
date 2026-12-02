# Family profiles

The signed-in profile menu lists the learner profiles linked to that account.
Select a child and hand them the device once their name and animal avatar appear.
Their progress is recorded on their own WordPress user account. Use **Back to
parent profile** in the child's menu to return to the parent who switched in.

Each parent can set or remove their own four-digit **Parent PIN** in the profile
menu. When set, the child session prompts for it on return. A child who signed
in directly has their usual account and needs to sign out before a parent can
sign in. The same applies if the original parent session expired or was signed
out elsewhere.

**Add child profile** creates a learner for the signed-in parent. It needs a
display name. The site assigns the learner a random account password and an
animal avatar. Each parent can add up to twelve profiles. Submitting the same
name again selects the existing entry in the menu.

Children can open **Change picture** in their profile menu and select an
available animal. The initial stays on the avatar. Pictures in use by siblings
are unavailable, including siblings who share either parent. The server checks
availability again when saving.

## Site setup

To link existing learners or give both parents access to the same child, a
trusted WordPress operator can call `ll_tools_family_link_child($parent_id,
$child_id)` separately for each parent and check the result. Existing accounts
keep their permissions and study history. Links are scoped to the current
WordPress site. The helper accepts read-only learners or subscribers and checks
effective capabilities before a switch.

Use the site option `ll_tools_family_avatar_pool` for a small list of published
animal image attachment IDs. `ll_tools_family_assign_avatar($child_id)` picks
an avatar once after linking an existing child. Newly created profiles receive
one automatically. The selector prefers an animal the child's siblings do not
already use. Sites without photo choices use built-in animal symbols.

The optional `ll_tools_family_avatar_crops` site option maps attachment IDs
to square crop coordinates `[left, top, size]` expressed as fractions of the
square thumbnail. Use a size from 0.35 to 1 and keep the crop inside the
thumbnail. This frames the photo in the profile circle and picture picker.

`ll_tools_family_create_child($parent_ids, $name, $login)` is available to
trusted operators to create and link a learner for several parents at once.
To remove a relationship, remove the specific parent's ID from the child's
user meta using `ll_tools_family_parent_meta_key()` and clear that child's user
cache. Removing a link immediately invalidates its return authorization.

## Session boundaries

The AJAX actions require a current native WordPress browser cookie and nonce
on a POST. The child receives a separate learner session. A server-side
encrypted record ties that exact child session to the original parent session
and its expiry. Returning consumes the child session and resumes the original
parent session through a native cookie. The browser response carries only the
navigation URL. The parent PIN is hashed and failed guesses are rate-limited
across that parent's child sessions.
