<?php

return [
    'title' => 'Trusted retailers',
    'subtitle' => 'The AI price finder searches only these retailers for a store\'s country. A country without active retailers is searched on the open web.',
    'form_subtitle' => 'Use the retailer\'s main domain; its subdomains are included.',
    'back' => 'AI settings',
    'add' => 'Add retailer',
    'save' => 'Save retailer',
    'search' => 'Search retailers',
    'edit_named' => 'Edit :name',
    'delete_named' => 'Delete :name',
    'delete_message' => 'The price finder will stop citing this retailer for its country.',
    'created' => ':name added.',
    'updated' => ':name updated.',
    'deleted' => ':name deleted.',
    'active' => 'Active',
    'inactive' => 'Off',
    'active_help' => 'Only active retailers are searched.',
    'domain_help' => 'For example noon.com — a pasted link is reduced to its domain.',
    'empty_title' => 'No trusted retailers yet',
    'empty_description' => 'Add the retailers shoppers compare prices with in each country you sell to.',
    'fields' => [
        'country' => 'Country',
        'name' => 'Retailer',
        'domain' => 'Domain',
        'status' => 'Status',
        'active' => 'Active',
    ],
    'errors' => [
        'duplicate' => 'This domain is already listed for that country.',
    ],
];
