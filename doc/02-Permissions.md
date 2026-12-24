# Permissions

Everyone with access to the module (`module/topology`) sees the plans. With `topology/edit` you can change them for
everyone: create, rename and delete plans, use the edit mode, save the view and the positions. The configuration tab
needs `config/modules`.

Two restrictions limit this to some plans. Each is a list of plan names separated by commas, `*` stands for any text,
like `Office, Customer *`. Without them a role sees and edits all plans.

| Restriction            | A role with it                        |
|------------------------|---------------------------------------|
| `topology/filter/view` | sees only these plans                 |
| `topology/filter/edit` | edits only these of the plans it sees |

The restrictions of several roles add up. A role without them does not lift those of another role: a user with
one restricted role stays restricted. A plan can only be created or renamed with a name its user may edit.

Hosts and services are shown as in Icinga DB Web, so the restrictions of the user's roles apply: an element whose
host the user may not see has no state, address, values or link. Its box and label stay, a plan shows all its
elements to everyone who sees it. The same goes for a plan that is an element of another plan: without the right to
see it, the element shows neither its name nor its problems.

Who edits a plan sees what is stored in it, also the names of hosts and services their roles hide in Icinga DB Web.
Their state and values stay hidden.

An extension can put buttons on a plan that do something, like a check. They work for everyone who sees the plan, but
always with the permissions of the user who clicks, never with those of the user who built the plan.
