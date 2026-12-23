# Family profiles

The signed-in profile menu lists the learner profiles linked to that account.
Select a child and hand them the device once their name and animal avatar appear.
Their progress is recorded on their own WordPress user account. Use **Back to
parent profile** in the child's menu to return to the parent who switched in.

Each parent can set or remove their own four-digit **Parent PIN** in the profile
menu. When set, the child session prompts for it on return. If the child signed
in directly, or the original parent session expired or was signed out elsewhere,
the child's menu offers a parent sign-in. It opens the site's normal sign-in
form while keeping the child signed in until a parent signs in. The form
returns to the previous public page. When switching profiles, a wordset the
incoming profile cannot access leads to the homepage.

During signup, select **Add child profile** on the form and enter the child's
first name. Enter a birth year to choose the age-appropriate view, or leave it
blank to use **Ages 10+**. The assigned animal picture shows the child's initial as
you type. You can change it before submitting or later from the child's profile
menu. Select **Add another child profile** to add more children.

**Add child profile** creates a learner for the signed-in parent. It asks for a
display name and an optional birth year. The site assigns a random account password and an
animal avatar. Each parent can add up to twelve profiles. Submitting the same
name again selects the existing entry in the menu.

Use the settings gear beside a child's name to edit their display name,
birth year, or profile picture. Changes save in the menu. Either linked
parent can edit these settings. The site stores the year on the child's
private profile and uses the age they turn in the current calendar year.
Children with only a previous age-range setting keep that setting until a
parent adds a birth year. Clearing the year restores the previous range
or **Ages 10+** if no other range was set.

- **Ages 0–4** shows pictures and icons for lessons and games.
  Busy Pictures, Bubble Pop and Frog Pond launch from picture buttons above
  the lesson cards. Frog Pond uses pictures and icons without written choices.
  Bubble Pop cycles through its words until the player closes it.
  Lesson cards launch quizzes directly. The page offers lessons
  with Learn or Practice exercises playable with pictures or sound.
  Later lessons appear after their prerequisites are learned, with optional
  site-curated early lessons. The site footer is hidden. The profile menu and
  family leaderboard display names and labels.
- **Ages 5–9** shows lesson cards by picture, with accessible titles for screen
  readers. Suggested Learn and Practice activities show pictures, the mode name,
  and the word count. The red Hard button starts practice for that level's hard
  words. Levels open to quiz
  buttons and lessons. This view offers lesson pages, daily goals, and progress.
  Busy Pictures, Bubble Pop and Frog Pond launch from picture buttons, with a link to the
  full games page below. Study uses Learn, Practice, and Listen.
- **Ages 10+** uses the standard learning layout, including lesson pages and
  detailed progress.

Children under 10 see five stars on each vocabulary lesson card. Ages 5–9
also see stars on level cards and lesson previews. Any study, including
listening, earns the first star. Learning all the words earns the fifth.
A completed level keeps its five stars alongside the green check.

New lesson stars get a star burst and a short chime on the wordset page.
The fifth star gets a different chime and a wave across all five stars.

A course with a picture-game starter also offers Dragon Hatchery. Both games
use the starter until five eligible studied pictures are available. Each dragon
hatches after three correct answers. The two games can open from the child
home even if the course has no Bubble Pop lessons.

Frog Pond uses the child's studied picture words when enough are available.
If the child has started studying but cannot play a full round yet, Frog Pond
can use the course's starter lesson. The same game permissions, child content
filters and media requirements apply. Bubble Pop keeps its own study cycle.

In Frog Pond, children ages 0–4 can keep trying and the frog never sinks.
For ages 5–9, the frog sinks on the second mistake of a crossing.
For ages 10+, adults and guests, the frog sinks on the first mistake.
Both wrong pads sink and the correct answer stays visible until replay.
The same rules apply from the home shortcut and the Games page, including
when the course hides written choices.

The game buttons on the two youngest home pages use the Games catalog
animations, with still previews for reduced motion. On phones the buttons
stack one per row.

For ages 0–4, the site suppresses pinch zoom, long-press menus on images and
links, and browser navigation gestures that dismiss a quiz or game. Use the
activity's Close button to return to the wordset. Device navigation and
incoming calls are controlled by the operating system.

The wordset background is warm yellow for ages 0–4, pale blue for ages 5–9,
and light tan for ages 10+ and adults. Both younger views use larger lesson
buttons. Learn uses the same gray as New words. For ages 0–4, Practice uses
the blue from In progress and Listen uses orange. The quiz backgrounds
match those controls. In Listen, the picture fades in after the first recording
and the following recordings are spaced evenly. Tapping the activity gives
visual feedback. Ages 0–4 see a centered picture without playback buttons.
Ages 5–9 can pause, resume, and go to the previous or next word. Quiz rounds
show at most four word choices for ages 0–4 and six for ages 5–9.

Word starring, Due for Review, Self Check, and Gender are available from **Ages 10+**.
All three age ranges use the site's child content choices. Lesson captions and
speech feedback for linked children use the word's normal spelling.

Open **Change picture** in the profile menu to choose an avatar. Adult accounts
can choose from 16 photos or switch back to the default silhouette. Child
profiles can choose an available animal. Pictures in use by siblings are
unavailable, including siblings who share either parent. The server checks
availability again when saving. The initial stays on the avatar, and a successful
change plays a short sound and highlights the new picture.

Child profiles get short sound effects for activity completions and game
milestones. Sound is available after interacting with the page. The animations
respect the device's reduced-motion setting.

## Family points

The coin next to the profile button shows your family points across all wordsets
on the site. Points no longer expire. When the site switches to all-time
points, everyone keeps the points in their previous 30-day window. Earlier
rounds stay excluded. Most recorded word rounds earn one point.
In Self Check, correct and close answers earn a point. Incorrect and “I don’t
know” answers still advance the Self Check daily goal.
In Gender, answering a round earns one point at any of the three difficulty
levels, including an incorrect or “I don’t know” answer. A later round can
earn another point for the same word. In Listen, the first fully played round
earns one point for that activity. Playing more rounds or looping the playlist
in the same activity keeps that total at one.

Listen sends a separate `listening_activity` event for that point. New
events include the lesson ID when the active course identifies it uniquely.
Older tabs may retry a saved event with only the lesson name. On sites with
isolated courses, look up that name only within the event's course. A missing
or ambiguous match leaves the point at course level. A failed database read
keeps the event queued for retry. Replaying the same event ID earns no
additional point. Word exposure uses its own `category_study` event.

Open the coin to see the family ranking. The highest positive score earns a
crown on the profile badge. Profiles tied for first share the crown.
The coin badge counts up and pulses for adults and children ages 5 and up
when they return to the wordset with newly earned points. If a quiz closes
while the last round is saving, the badge updates as soon as the save returns.

The ranking is private to the signed-in family. Parents see their linked
children and the other parents of those children. Children see their linked
parents and the children who share either parent.

The site stores the old window’s inclusive UTC start once in
`ll_tools_family_points_start_utc`. Activity cleanup, course resets and word
deletion preserve earned coins in one total per learner and site. Each
operation adds the coins to that total in the same transaction
that deletes the detailed records. Standings combine these totals with the
remaining eligible records in one query. Personal data erasure removes both.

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

Set the `ll_tools_young_child_early_lessons` term meta on a wordset to an
ordered list of category IDs that the youngest profiles can open early.
These lessons follow the starting lessons and precede later unlocked lessons.
An early lesson must still be public and available to the child. Learning it
early does not waive prerequisites for other lessons.

`ll_tools_family_create_child($parent_ids, $name, $login, birth_year: $year)`
is available to trusted operators to create and link a learner for several
parents at once. Use `ll_tools_family_set_child_birth_year($parent_id, $child_id, $year)`
for an existing child, or pass `null` to clear the year. The older range
setting accepts `0-4`, `5-9`, and `10+` and provides a fallback when a
birth year is unavailable. It accepts the legacy `5+` value as `10+`.
To remove a relationship, remove the specific parent's ID from the child's
user meta using `ll_tools_family_parent_meta_key()` and clear that child's user
cache. Removing a link immediately invalidates its return authorization.

The site-local `ll_tools_child_profile_hidden_content` option accepts lists
named `categories`, `words`, and `lessons` containing IDs of categories,
individual vocabulary posts, and content lesson posts. Use a category for a
whole topic and individual words when the rest of a lesson is suitable.
A word in an excluded category stays out of child activities even when it
also belongs to an available category. The option can be updated without
changing a term's ordinary public or private visibility.

## Session boundaries

The AJAX actions require a current native WordPress browser cookie and nonce
on a POST. The child receives a separate learner session that inherits the
parent's “Keep me signed in” choice. A newly switched, remembered child session
survives a browser restart and expires when the original parent session
expires. A session-only child sign-in ends when the browser closes and has
a maximum lifetime of two days or the remaining parent session, whichever
is shorter. A server-side
encrypted record ties that exact child session to the original parent session
and its expiry. Returning resumes the original parent session through a native
cookie and preserves its expiry. The next request authenticated as that parent
confirms the switch and ends the child session. If the response is interrupted
before the parent cookie arrives, the child stays signed in and can try the
return again. The parent PIN is hashed and failed guesses are rate-limited
across that parent's child sessions.
