# Notes: lang

## `lang/fr/auth.php`

**`return [`**

Sign-in messages (#223). `failed` never says whether the address has an
account: an unknown address and a wrong password must read the same.

## `lang/fr/notifications.php`

**`return [`**

The account emails (#223), the first messages a new renter or agent gets.
Wording avoids gendered agreements ("toutes vos sessions ont été fermées",
never "vous avez été déconnecté"), because the reader's gender is unknown.

In `plan_end`, the sentences are split by kind (`subscription`, `promotion`, `offer`),
because "terminé" and "terminée" follow the noun.

## `lang/fr/passwords.php`

**`return [`**

Password recovery messages (#223). `sent` is the same whether or not the
address has an account, so "forgot password" can't be used to find out.

## `lang/fr/validation.php`

**`return [`**

Laravel's validation messages, in French (#223). The client shows a field's
message as Laravel sends it, so this file is user-facing copy.

Messages say "Le champ :attribute …" rather than agreeing with the field's
gender, because :attribute is filled in at run time ("le champ adresse
e-mail", "le champ nom"). A field that needs a sentence of its own gets one
under `custom`, as `email.unique` does.

**`'neighbourhood_reference' => 'Ce quartier n’est pas dans la liste.',`**

NeighbourhoodReference (#167): the value isn't a neighbourhood of the list.

**`'attributes' => [`**

The fields as people know them, so a message reads "le champ prénom",
never "le champ first_name".

## `lang/fr/home.php`

The six rooms of the home page. The order is the order of the rooms in
`resources/home/house.js`, and `HomePageTest` checks that every listed operation
exists. When a route is renamed or removed, change it here too.
