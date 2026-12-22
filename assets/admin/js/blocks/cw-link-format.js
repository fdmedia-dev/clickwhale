/**
 * Block editor toolbar button: turn the selected text into a ClickWhale link (#468).
 * Search existing links, or create a new one and insert it.
 */
(function () {
    'use strict';

    const
        __ = wp.i18n.__,
        el = wp.element.createElement,
        Fragment = wp.element.Fragment,
        useState = wp.element.useState,
        useEffect = wp.element.useEffect,
        richText = wp.richText,
        BlockControls = wp.blockEditor.BlockControls,
        components = wp.components,
        apiFetch = wp.apiFetch;

    const
        NAME = 'clickwhale/link',
        data = window.clickwhaleLinkFormat || {},
        homeUrl = data.homeUrl || '/',
        slugPrefix = data.slugPrefix || '';

    const settings = {
        title: __('ClickWhale Link', 'clickwhale'),
        tagName: 'a',
        className: 'clickwhale-link',
        attributes: {
            url: 'href',
            target: 'target',
            rel: 'rel'
        }
    };

    const icon = el('img', {
        src: data.iconUrl,
        alt: '',
        width: 20,
        height: 20,
        style: {display: 'block'}
    });

    // `placement` replaced `position` in WordPress 6.1, together with `useAnchor`.
    const positionProps = richText.useAnchor ? {placement: 'bottom'} : {position: 'bottom center'};

    /**
     * Same alphabet and length as Links_Helper::generate_random_slug().
     */
    function randomSlug() {
        const chars = 'abcdefghijklmnopqrstuvwxyz';
        let slug = '';

        for (let i = 0; i < 6; i++) {
            slug += chars.charAt(Math.floor(Math.random() * chars.length));
        }

        return slugPrefix + slug;
    }

    /**
     * Popover position: `useAnchor` since WordPress 6.1, `useAnchorRef` before. WordPress 6.1-6.2
     * read `value.start`/`value.end` in `useAnchor`, so it must be passed; 6.3+ ignores it.
     */
    function usePopoverAnchor(contentRef, value) {
        if (richText.useAnchor) {
            return {anchor: richText.useAnchor({editableContentElement: contentRef.current, value: value, settings: settings})};
        }

        return {anchorRef: richText.useAnchorRef({ref: contentRef, value: value, settings: settings})};
    }

    function SearchResults(props) {
        if (props.loading) {
            return el('div', {className: 'clickwhale-link-format__status'}, el(components.Spinner));
        }

        if (!props.results.length) {
            return el('p', {className: 'clickwhale-link-format__status'}, __('No links found.', 'clickwhale'));
        }

        return el('ul', {className: 'clickwhale-link-format__results'},
            props.results.map(function (link) {
                return el('li', {key: link.id},
                    el(components.Button, {
                        className: 'clickwhale-link-format__result',
                        onClick: function () {
                            props.onSelect(link);
                        }
                    },
                        el('strong', null, link.title || link.slug),
                        el('span', null, '/' + link.slug)
                    )
                );
            })
        );
    }

    function CreateForm(props) {
        const form = props.form;

        function field(key) {
            return function (value) {
                props.onChange(Object.assign({}, form, {[key]: value}));
            };
        }

        return el('form', {
                className: 'clickwhale-link-format__create',
                onSubmit: function (event) {
                    event.preventDefault();
                    props.onSubmit();
                }
            },
            el(components.TextControl, {
                label: __('Target URL', 'clickwhale'),
                type: 'url',
                value: form.targetUrl,
                onChange: field('targetUrl'),
                placeholder: 'https://',
                required: true
            }),
            el(components.TextControl, {
                label: __('Slug', 'clickwhale'),
                help: homeUrl + form.slug,
                value: form.slug,
                onChange: field('slug'),
                required: true
            }),
            el(components.CheckboxControl, {
                label: __('Nofollow', 'clickwhale'),
                checked: form.nofollow,
                onChange: field('nofollow')
            }),
            el(components.CheckboxControl, {
                label: __('Sponsored', 'clickwhale'),
                checked: form.sponsored,
                onChange: field('sponsored')
            }),
            el(components.CheckboxControl, {
                label: __('Open in new tab', 'clickwhale'),
                checked: form.newTab,
                onChange: field('newTab')
            }),
            props.error && el(components.Notice, {status: 'error', isDismissible: false}, props.error),
            el('div', {className: 'clickwhale-link-format__actions'},
                el(components.Button, {variant: 'tertiary', onClick: props.onCancel}, __('Back', 'clickwhale')),
                el(components.Button, {
                    variant: 'primary',
                    type: 'submit',
                    isBusy: props.saving,
                    disabled: props.saving || !form.targetUrl || !form.slug
                }, props.saving ? __('Creating…', 'clickwhale') : __('Create & Insert', 'clickwhale'))
            )
        );
    }

    function Edit(props) {
        const
            value = props.value,
            anchorProps = usePopoverAnchor(props.contentRef, value),
            [isOpen, setOpen] = useState(false),
            [mode, setMode] = useState('search'),
            [search, setSearch] = useState(''),
            [results, setResults] = useState([]),
            [loading, setLoading] = useState(false),
            [form, setForm] = useState({}),
            [saving, setSaving] = useState(false),
            [error, setError] = useState('');

        // Debounced search while the popover shows the search view.
        useEffect(function () {
            if (!isOpen || 'search' !== mode) {
                return;
            }

            let cancelled = false;
            setLoading(true);

            const timer = setTimeout(function () {
                apiFetch({path: '/clickwhale/v1/link-search?search=' + encodeURIComponent(search)})
                    .then(function (links) {
                        if (!cancelled) {
                            setResults(links);
                        }
                    })
                    .catch(function () {
                        if (!cancelled) {
                            setResults([]);
                        }
                    })
                    .finally(function () {
                        if (!cancelled) {
                            setLoading(false);
                        }
                    });
            }, 250);

            return function () {
                cancelled = true;
                clearTimeout(timer);
            };
        }, [isOpen, mode, search]);

        function selectedText() {
            return value.text.slice(value.start, value.end);
        }

        function open() {
            setMode('search');
            setSearch('');
            setError('');
            setOpen(true);
        }

        function close() {
            setOpen(false);
        }

        function startCreate() {
            setForm({
                targetUrl: '',
                slug: randomSlug(),
                nofollow: !!data.nofollow,
                sponsored: !!data.sponsored,
                newTab: !!data.newTab
            });
            setError('');
            setMode('create');
        }

        function applyLink(link) {
            const rel = [link.nofollow ? 'nofollow' : '', link.sponsored ? 'sponsored' : ''].filter(Boolean).join(' ');
            const format = {type: NAME, attributes: {url: link.url}};

            if (link.newTab) {
                format.attributes.target = '_blank';
            }

            if (rel) {
                format.attributes.rel = rel;
            }

            let next;

            if (richText.isCollapsed(value)) {
                // Nothing selected: insert the link title as the link text.
                const text = link.title || link.url;
                next = richText.insert(value, richText.applyFormat(richText.create({text: text}), format, 0, text.length));
            } else {
                // Replace other links (core link, other plugins) on the selection instead of nesting <a> tags.
                next = value;
                wp.data.select('core/rich-text').getFormatTypes().forEach(function (type) {
                    if ('a' === type.tagName && NAME !== type.name) {
                        next = richText.removeFormat(next, type.name);
                    }
                });
                next = richText.applyFormat(next, format);
            }

            props.onChange(next);
            close();
            props.onFocus();
        }

        function createLink() {
            setSaving(true);
            setError('');

            const title = selectedText().trim() || form.targetUrl;

            apiFetch({
                path: '/clickwhale/v1/quick-add',
                method: 'POST',
                data: {
                    title: title,
                    target_url: form.targetUrl,
                    slug: form.slug,
                    nofollow: form.nofollow,
                    sponsored: form.sponsored,
                    link_target: form.newTab ? 'blank' : 'self'
                }
            })
                .then(function (link) {
                    applyLink({
                        title: link.title,
                        url: link.url,
                        newTab: 'blank' === link.link_target,
                        nofollow: link.nofollow,
                        sponsored: link.sponsored
                    });
                })
                .catch(function (err) {
                    setError((err && err.message) || __('Could not create the link.', 'clickwhale'));
                })
                .finally(function () {
                    setSaving(false);
                });
        }

        return el(Fragment, null,
            el(BlockControls, null,
                el(components.ToolbarGroup, null,
                    el(components.ToolbarButton, {
                        icon: icon,
                        title: props.isActive ? __('Remove ClickWhale Link', 'clickwhale') : __('ClickWhale Link', 'clickwhale'),
                        isActive: props.isActive,
                        onMouseDown: function (event) {
                            // Keep the text selection.
                            event.preventDefault();
                        },
                        onClick: function () {
                            if (props.isActive) {
                                props.onChange(richText.removeFormat(value, NAME));
                                props.onFocus();
                            } else {
                                open();
                            }
                        }
                    })
                )
            ),
            isOpen && el(components.Popover, Object.assign({
                    className: 'clickwhale-link-format',
                    focusOnMount: 'firstElement',
                    onClose: close
                }, positionProps, anchorProps),
                el('div', {className: 'clickwhale-link-format__body'},
                    'create' === mode
                        ? el(CreateForm, {
                            form: form,
                            error: error,
                            saving: saving,
                            onChange: setForm,
                            onSubmit: createLink,
                            onCancel: function () {
                                setMode('search');
                            }
                        })
                        : el(Fragment, null,
                            el(components.TextControl, {
                                label: __('Search ClickWhale links', 'clickwhale'),
                                hideLabelFromVision: true,
                                placeholder: __('Search ClickWhale links…', 'clickwhale'),
                                value: search,
                                onChange: setSearch
                            }),
                            el(SearchResults, {results: results, loading: loading, onSelect: applyLink}),
                            el(components.Button, {
                                variant: 'secondary',
                                className: 'clickwhale-link-format__new',
                                onClick: startCreate
                            }, __('Create new ClickWhale link', 'clickwhale'))
                        )
                )
            )
        );
    }

    richText.registerFormatType(NAME, Object.assign({}, settings, {edit: Edit}));
})();
