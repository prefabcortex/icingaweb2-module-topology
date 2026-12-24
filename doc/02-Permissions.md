# Permissions

Everyone with access to the module (`module/topology`) sees the plans. The configuration tab needs `config/modules`.

Hosts and services are shown as in Icinga DB Web, so the restrictions of the user's roles apply: an element whose
host the user may not see has no state, address, values or link. Its box and label stay, a plan shows all its
elements to everyone who sees it.
