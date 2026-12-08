import js from '@eslint/js';
import prettier from 'eslint-config-prettier';
import react from 'eslint-plugin-react';
import reactHooks from 'eslint-plugin-react-hooks';
import jsxA11y from 'eslint-plugin-jsx-a11y';
import globals from 'globals';
import typescript from 'typescript-eslint';

/** @type {import('eslint').Linter.Config[]} */
export default [
    js.configs.recommended,
    ...typescript.configs.recommended,
    {
        ...react.configs.flat.recommended,
        ...react.configs.flat['jsx-runtime'], // Required for React 17+
        languageOptions: {
            globals: {
                ...globals.browser,
            },
        },
        rules: {
            'react/react-in-jsx-scope': 'off',
            'react/prop-types': 'off',
            'react/no-unescaped-entities': 'off',
        },
        settings: {
            react: {
                version: 'detect',
            },
        },
    },
    // S8-B2 Accessibility checks on every mentoring screen (mentors, teams and the team workspace), as errors in CI.
    {
        ...jsxA11y.flatConfigs.recommended,
        files: ['resources/js/pages/mentorship/**/*.tsx', 'resources/js/pages/teams/**/*.tsx', 'resources/js/pages/workspace/**/*.tsx', 'resources/js/components/mentorship/**/*.tsx', 'resources/js/components/workspace/**/*.tsx'],
        rules: {
            ...jsxA11y.flatConfigs.recommended.rules,
            // Our own components (Input, Select, Checkbox) forward labels; check native controls too.
            'jsx-a11y/label-has-associated-control': ['error', { assert: 'either', controlComponents: ['Input', 'Textarea', 'Checkbox', 'Select', 'Switch'], depth: 3 }],
            'jsx-a11y/no-autofocus': 'off',
            // Scrollable tables are focusable regions so keyboard users can scroll them (WCAG 2.1.1).
            'jsx-a11y/no-noninteractive-tabindex': ['error', { roles: ['tabpanel', 'region'] }],
        },
    },
    {
        plugins: {
            'react-hooks': reactHooks,
        },
        rules: {
            'react-hooks/rules-of-hooks': 'error',
            'react-hooks/exhaustive-deps': 'warn',
        },
    },
    {
        ignores: ['vendor', 'node_modules', 'public', 'bootstrap/ssr', 'tailwind.config.js', 'mobile/**'],
    },
    prettier, // Turn off all rules that might conflict with Prettier
];
