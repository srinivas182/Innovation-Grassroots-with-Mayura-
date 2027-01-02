import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { Check, Download, FileText, Plus, Trash2, Upload } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

import { askConfirm } from '@/components/app-feedback';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { DateInput } from '@/components/ui/date-input';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { PageHeader } from '@/components/ui/page-header';
import { Textarea } from '@/components/ui/textarea';
import { FormSteps, StepReview } from '@/components/ux/form-steps';
import { VentureTabs } from '@/components/ventures/venture-tabs';
import AppLayout from '@/layouts/app-layout';
import { label } from '@/lib/labels';
import { cn } from '@/lib/utils';

type Option = { value: string; label: string };
type Step = 'company' | 'people' | 'documents';

type Person = {
    id?: number;
    name: string;
    role: 'director' | 'shareholder' | 'both' | 'team_member';
    is_founder?: boolean;
    shareholding: number | null;
    linked?: boolean;
};

interface DocRow {
    id: number;
    name: string;
    size: number;
    type: string;
    uploadedAt: string;
    review: 'verified' | 'resubmit' | null;
    reviewNote: string | null;
    url: string;
}

interface VentureData {
    slug: string;
    name: string;
    kind: 'team_project' | 'market_ready';
    team_id: number | null;
    tagline: string | null;
    description: string | null;
    legal_name: string | null;
    cipc_number: string | null;
    bbbee_level: string | null;
    black_ownership: number | null;
    black_women_ownership: number | null;
    black_youth_ownership: number | null;
    founded_on: string | null;
    website: string | null;
    stage: string;
    sector: string | null;
    province: string | null;
    status: string;
    statusLabel: string;
    payUrl?: string | null;
    people: Person[];
    folders: { id: number; name: string; documents: DocRow[] }[];
}

interface Props {
    step: Step;
    steps: Step[];
    venture: VentureData | null;
    teams: { id: number; name: string }[];
    canMarketReady: boolean;
    provinces: Option[];
    sectors: string[];
    stages: string[];
    bbbeeLevels: Record<string, string>;
    limits?: { maxMb: number; extensions: string[] };
}

const STEP_LABELS: Record<Step, string> = { company: 'Company', people: 'People', documents: 'Documents' };
const ROLE_LABELS: Record<Person['role'], string> = {
    director: 'Director',
    shareholder: 'Shareholder',
    both: 'Director and shareholder',
    team_member: 'Team member',
};
/** What belongs in each standard folder, so founders upload the right document. */
const FOLDER_HINTS: Record<string, string> = {
    Company: 'CIPC registration certificate (CoR14.3), MOI, B-BBEE affidavit',
    Financial: 'Bank confirmation letter, bank statements, management accounts',
    Legal: 'Shareholder agreement, contracts with customers or suppliers',
    'Intellectual property': 'Patent, trade mark or design registration, licences',
    Team: 'CVs of the founders and key people',
};
/** S64 Mohit 31 Dec, point 8: each of these needs at least one document before the venture goes to HQ (Team is optional). */
const REQUIRED_FOLDERS = ['Company', 'Financial', 'Legal', 'Intellectual property'];
const selectClass = 'border-input bg-background h-11 w-full rounded-md border px-3 text-sm';
const pretty = (s: string) => label(s);
const fileSize = (b: number) => (b > 1048576 ? `${(b / 1048576).toFixed(1)} MB` : `${Math.max(1, Math.round(b / 1024))} KB`);

function CompanyStep({ venture, teams, canMarketReady, provinces, sectors, stages, bbbeeLevels }: Props) {
    const form = useForm({
        kind: venture?.kind ?? (canMarketReady ? 'market_ready' : 'team_project'),
        team_id: venture?.team_id ?? teams[0]?.id ?? '',
        name: venture?.name ?? '',
        tagline: venture?.tagline ?? '',
        description: venture?.description ?? '',
        legal_name: venture?.legal_name ?? '',
        cipc_number: venture?.cipc_number ?? '',
        founded_on: venture?.founded_on ?? '',
        website: venture?.website ?? '',
        stage: venture?.stage ?? 'idea',
        sector: venture?.sector ?? '',
        province: venture?.province ?? '',
        bbbee_level: venture?.bbbee_level ?? '',
        black_ownership: venture?.black_ownership ?? ('' as number | ''),
        black_women_ownership: venture?.black_women_ownership ?? ('' as number | ''),
        black_youth_ownership: venture?.black_youth_ownership ?? ('' as number | ''),
    });
    const marketReady = form.data.kind === 'market_ready';

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        if (venture) form.patch(route('ventures.update', venture.slug));
        else form.post(route('ventures.store'));
    };

    return (
        <form onSubmit={submit} className="space-y-5">
            <FormSteps
                label={venture ? 'Company' : 'Register'}
                errors={form.errors}
                steps={[
                    ...(!venture
                        ? [
                              {
                                  title: 'What you are registering',
                                  fields: ['kind', 'team_id'],
                                  content: (
                                      <>
                                          {!venture && (
                                              <fieldset className="grid gap-2">
                                                  <legend className="mb-2 text-sm font-medium">What are you registering?</legend>
                                                  <div className="grid gap-2 sm:grid-cols-2">
                                                      {[
                                                          {
                                                              value: 'market_ready',
                                                              label: 'A registered business',
                                                              hint: 'Ready for investors and partners',
                                                              enabled: canMarketReady,
                                                          },
                                                          {
                                                              value: 'team_project',
                                                              label: 'A team project',
                                                              hint: 'Working with a mentor',
                                                              enabled: teams.length > 0,
                                                          },
                                                      ].map((o) => (
                                                          <label
                                                              key={o.value}
                                                              className={cn(
                                                                  'flex min-h-16 flex-col justify-center rounded-lg border px-4 py-2 text-sm',
                                                                  !o.enabled && 'cursor-not-allowed opacity-50',
                                                                  o.enabled && 'cursor-pointer',
                                                                  form.data.kind === o.value ? 'border-primary bg-primary/5' : 'hover:bg-muted',
                                                              )}
                                                          >
                                                              <input
                                                                  type="radio"
                                                                  className="sr-only"
                                                                  name="kind"
                                                                  disabled={!o.enabled}
                                                                  checked={form.data.kind === o.value}
                                                                  onChange={() => form.setData('kind', o.value as 'market_ready' | 'team_project')}
                                                              />
                                                              <span className="font-medium">{o.label}</span>
                                                              <span className="text-muted-foreground text-xs">
                                                                  {o.enabled
                                                                      ? o.hint
                                                                      : o.value === 'team_project'
                                                                        ? 'Only team leads can register a team project'
                                                                        : 'Needs the Founder role'}
                                                              </span>
                                                          </label>
                                                      ))}
                                                  </div>
                                                  <InputError message={form.errors.kind} />
                                              </fieldset>
                                          )}
                                          {!venture && form.data.kind === 'team_project' && (
                                              <div className="grid gap-2">
                                                  <Label htmlFor="team_id">Team</Label>
                                                  <select
                                                      id="team_id"
                                                      className={selectClass}
                                                      value={form.data.team_id}
                                                      onChange={(e) => form.setData('team_id', Number(e.target.value))}
                                                  >
                                                      {teams.map((t) => (
                                                          <option key={t.id} value={t.id}>
                                                              {t.name}
                                                          </option>
                                                      ))}
                                                  </select>
                                                  <InputError message={form.errors.team_id} />
                                              </div>
                                          )}
                                      </>
                                  ),
                              },
                          ]
                        : []),
                    {
                        title: 'Name and problem',
                        fields: ['name', 'tagline', 'description'],
                        ready: form.data.name.trim() !== '' && form.data.description.trim() !== '',
                        content: (
                            <>
                                <div className="grid gap-2">
                                    <Label htmlFor="name">{marketReady ? 'Trading name' : 'Project name'}</Label>
                                    <Input id="name" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
                                    <InputError message={form.errors.name} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="tagline">One-line description</Label>
                                    <Input
                                        id="tagline"
                                        maxLength={160}
                                        placeholder="e.g. Solar cold rooms for small farmers"
                                        value={form.data.tagline}
                                        onChange={(e) => form.setData('tagline', e.target.value)}
                                    />
                                    <InputError message={form.errors.tagline} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="description">What problem do you solve, and for whom?</Label>
                                    <Textarea
                                        id="description"
                                        rows={4}
                                        value={form.data.description}
                                        onChange={(e) => form.setData('description', e.target.value)}
                                    />
                                    <InputError message={form.errors.description} />
                                </div>
                            </>
                        ),
                    },
                    ...(marketReady
                        ? [
                              {
                                  title: 'Company details',
                                  fields: [
                                      'legal_name',
                                      'cipc_number',
                                      'founded_on',
                                      'website',
                                      'bbbee_level',
                                      'black_ownership',
                                      'black_women_ownership',
                                      'black_youth_ownership',
                                  ],
                                  content: (
                                      <>
                                          <div className="grid items-start gap-4 sm:grid-cols-2">
                                              <div className="grid gap-2">
                                                  <Label htmlFor="legal_name">Registered company name</Label>
                                                  <Input
                                                      id="legal_name"
                                                      value={form.data.legal_name}
                                                      onChange={(e) => form.setData('legal_name', e.target.value)}
                                                  />
                                                  <InputError message={form.errors.legal_name} />
                                              </div>
                                              <div className="grid gap-2">
                                                  <Label htmlFor="cipc_number">CIPC registration number</Label>
                                                  <Input
                                                      id="cipc_number"
                                                      placeholder="2021/123456/07"
                                                      inputMode="numeric"
                                                      value={form.data.cipc_number}
                                                      onChange={(e) => form.setData('cipc_number', e.target.value)}
                                                  />
                                                  <InputError message={form.errors.cipc_number} />
                                              </div>
                                              <div className="grid gap-2">
                                                  <Label htmlFor="founded_on">Date registered</Label>
                                                  <DateInput
                                                      id="founded_on"
                                                      value={form.data.founded_on}
                                                      onValue={(v) => form.setData('founded_on', v)}
                                                  />
                                                  <InputError message={form.errors.founded_on} />
                                              </div>
                                              <div className="grid gap-2">
                                                  <Label htmlFor="website">Website</Label>
                                                  <Input
                                                      id="website"
                                                      type="url"
                                                      placeholder="https://"
                                                      value={form.data.website}
                                                      onChange={(e) => form.setData('website', e.target.value)}
                                                  />
                                                  <InputError message={form.errors.website} />
                                              </div>
                                              <fieldset className="grid gap-3 rounded-xl border p-4 sm:col-span-2 sm:grid-cols-4">
                                                  <legend className="px-1 text-sm font-semibold">B-BBEE (optional)</legend>
                                                  <p className="text-muted-foreground text-xs sm:col-span-4">
                                                      Used only for reports to funders and programmes, never shown on your public profile. Each figure
                                                      is a share of the whole company, from 0 to 100, so they do not add up to 100. Black women and
                                                      black youth are part of black ownership, so neither can be higher than it. Example: black
                                                      ownership 60, black women 30, black youth 20.
                                                  </p>
                                                  <div className="grid gap-2">
                                                      <Label htmlFor="bbbee_level">B-BBEE level</Label>
                                                      <select
                                                          id="bbbee_level"
                                                          className="border-input bg-background h-11 rounded-md border px-3 text-sm"
                                                          value={form.data.bbbee_level}
                                                          onChange={(e) => form.setData('bbbee_level', e.target.value)}
                                                      >
                                                          <option value="">Not given</option>
                                                          {Object.entries(bbbeeLevels).map(([k, l]) => (
                                                              <option key={k} value={k}>
                                                                  {l}
                                                              </option>
                                                          ))}
                                                      </select>
                                                      <InputError message={form.errors.bbbee_level} />
                                                  </div>
                                                  {(
                                                      [
                                                          ['black_ownership', 'Black ownership (%)'],
                                                          ['black_women_ownership', 'Black women (%)'],
                                                          ['black_youth_ownership', 'Black youth (%)'],
                                                      ] as const
                                                  ).map(([name, label]) => (
                                                      <div key={name} className="grid gap-2">
                                                          <Label htmlFor={name}>{label}</Label>
                                                          <Input
                                                              id={name}
                                                              type="number"
                                                              min={0}
                                                              max={100}
                                                              step="0.01"
                                                              value={form.data[name]}
                                                              onChange={(e) =>
                                                                  form.setData(name, e.target.value === '' ? '' : Number(e.target.value))
                                                              }
                                                          />
                                                          <InputError
                                                              message={
                                                                  form.errors[name] ??
                                                                  (name !== 'black_ownership' &&
                                                                  form.data[name] !== '' &&
                                                                  form.data.black_ownership !== '' &&
                                                                  Number(form.data[name]) > Number(form.data.black_ownership)
                                                                      ? 'Cannot be higher than black ownership.'
                                                                      : Number(form.data[name]) > 100 || Number(form.data[name]) < 0
                                                                        ? 'Use a number from 0 to 100.'
                                                                        : undefined)
                                                              }
                                                          />
                                                      </div>
                                                  ))}
                                              </fieldset>
                                          </div>
                                      </>
                                  ),
                              },
                          ]
                        : []),
                    {
                        title: 'Stage and place',
                        fields: ['stage', 'sector', 'province'],
                        content: (
                            <>
                                <p className="text-muted-foreground text-xs">All three are required (*).</p>
                                <div className="grid gap-4 sm:grid-cols-3">
                                    <div className="grid content-start gap-2">
                                        <Label htmlFor="stage">Stage *</Label>
                                        <select
                                            id="stage"
                                            required
                                            className={selectClass}
                                            value={form.data.stage}
                                            onChange={(e) => form.setData('stage', e.target.value)}
                                        >
                                            {stages.map((s) => (
                                                <option key={s} value={s}>
                                                    {pretty(s)}
                                                </option>
                                            ))}
                                        </select>
                                        <InputError message={form.errors.stage} />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="sector">Sector *</Label>
                                        <select
                                            id="sector"
                                            required
                                            aria-invalid={form.errors.sector ? true : undefined}
                                            className={selectClass}
                                            value={form.data.sector}
                                            onChange={(e) => form.setData('sector', e.target.value)}
                                        >
                                            <option value="">Choose</option>
                                            {sectors.map((s) => (
                                                <option key={s} value={s}>
                                                    {pretty(s)}
                                                </option>
                                            ))}
                                        </select>
                                        <InputError message={form.errors.sector} />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="province">Province *</Label>
                                        <select
                                            id="province"
                                            required
                                            aria-invalid={form.errors.province ? true : undefined}
                                            className={selectClass}
                                            value={form.data.province}
                                            onChange={(e) => form.setData('province', e.target.value)}
                                        >
                                            <option value="">Choose</option>
                                            {provinces.map((p) => (
                                                <option key={p.value} value={p.value}>
                                                    {p.label}
                                                </option>
                                            ))}
                                        </select>
                                        <InputError message={form.errors.province} />
                                    </div>
                                </div>
                            </>
                        ),
                    },
                ]}
                review={
                    <StepReview
                        rows={[
                            ['Name', form.data.name],
                            ['One line', form.data.tagline],
                            ...(marketReady
                                ? ([
                                      ['Company', form.data.legal_name],
                                      ['CIPC number', form.data.cipc_number],
                                  ] as [string, string][])
                                : []),
                            ['Stage', pretty(form.data.stage)],
                            ['Sector', form.data.sector ? pretty(form.data.sector) : ''],
                            ['Province', provinces.find((p) => p.value === form.data.province)?.label ?? ''],
                        ]}
                    />
                }
                submit={
                    <Button type="submit" disabled={form.processing}>
                        Save and continue
                    </Button>
                }
            />
        </form>
    );
}

function PeopleStep({ venture }: { venture: VentureData }) {
    const form = useForm<{ people: Person[] }>({ people: venture.people });
    const errors = form.errors as Record<string, string>;
    const total = form.data.people.reduce((s, p) => s + (Number(p.shareholding) || 0), 0);
    const update = (i: number, patch: Partial<Person>) =>
        form.setData(
            'people',
            form.data.people.map((p, j) => (j === i ? { ...p, ...patch } : p)),
        );

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.put(route('ventures.people.update', venture.slug));
    };

    return (
        <form onSubmit={submit} className="space-y-4">
            <p className="text-muted-foreground text-sm">Add every director and shareholder. Investors check this against CIPC records.</p>
            <ul className="space-y-3">
                {form.data.people.map((p, i) => (
                    <li key={p.id ?? `new-${i}`} className="grid gap-3 rounded-lg border p-3 sm:grid-cols-[1fr_200px_110px_auto] sm:items-end">
                        <div className="grid gap-1.5">
                            <Label htmlFor={`p-name-${i}`}>Name</Label>
                            <Input id={`p-name-${i}`} value={p.name} onChange={(e) => update(i, { name: e.target.value })} />
                            <InputError message={errors[`people.${i}.name`]} />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor={`p-role-${i}`}>Role</Label>
                            <select
                                id={`p-role-${i}`}
                                className={selectClass}
                                value={p.role}
                                onChange={(e) => update(i, { role: e.target.value as Person['role'] })}
                            >
                                {Object.entries(ROLE_LABELS).map(([v, l]) => (
                                    <option key={v} value={v}>
                                        {l}
                                    </option>
                                ))}
                            </select>
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor={`p-share-${i}`}>Shares %</Label>
                            <Input
                                id={`p-share-${i}`}
                                type="number"
                                min={0}
                                max={100}
                                step="0.01"
                                inputMode="decimal"
                                value={p.shareholding ?? ''}
                                onChange={(e) => update(i, { shareholding: e.target.value === '' ? null : Number(e.target.value) })}
                            />
                            <InputError message={errors[`people.${i}.shareholding`]} />
                        </div>
                        {p.is_founder ? (
                            <Badge variant="info" className="mb-3 justify-self-start">
                                Founder
                            </Badge>
                        ) : (
                            <Button
                                type="button"
                                size="icon"
                                variant="ghost"
                                aria-label={`Remove ${p.name || 'person'}`}
                                onClick={() =>
                                    form.setData(
                                        'people',
                                        form.data.people.filter((_, j) => j !== i),
                                    )
                                }
                            >
                                <Trash2 className="size-4" />
                            </Button>
                        )}
                    </li>
                ))}
            </ul>
            <div className="flex flex-wrap items-center justify-between gap-3">
                <Button
                    type="button"
                    variant="outline"
                    onClick={() => form.setData('people', [...form.data.people, { name: '', role: 'shareholder', shareholding: null }])}
                >
                    <Plus className="size-4" /> Add person
                </Button>
                <span className={cn('text-sm', total > 100 ? 'font-medium text-red-700 dark:text-red-300' : 'text-muted-foreground')}>
                    Total shareholding: {Math.round(total * 100) / 100}%
                </span>
            </div>
            <InputError message={errors.people} />
            <div className="flex justify-between">
                <Button asChild variant="ghost">
                    <Link href={route('ventures.setup', [venture.slug, 'company'])}>Back</Link>
                </Button>
                <Button type="submit" disabled={form.processing}>
                    Save and continue
                </Button>
            </div>
        </form>
    );
}

function DocumentsStep({ venture, limits }: { venture: VentureData; limits: NonNullable<Props['limits']> }) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const upload = useForm<{ file: File | null; folder_id: number }>({ file: null, folder_id: venture.folders[0]?.id ?? 0 });
    const draft = venture.status === 'draft';
    // S58 Issues 30 Dec: check the file before sending it, and show the problem under the folder it was meant for.
    const [problem, setProblem] = useState<{ folder: number; text: string } | null>(null);
    const [lastFolder, setLastFolder] = useState<number | null>(null);

    const send = (folderId: number, el: HTMLInputElement) => {
        const file = el.files?.[0];
        if (!file) return;
        const ext = file.name.split('.').pop()?.toLowerCase() ?? '';
        const text = !limits.extensions.includes(ext)
            ? `“${file.name}” is not a file type we take. Upload ${limits.extensions.join(', ').toUpperCase()}.`
            : file.size > limits.maxMb * 1048576
              ? `“${file.name}” is ${fileSize(file.size)}. Files can be up to ${limits.maxMb} MB.`
              : file.size === 0
                ? `“${file.name}” is empty. Check it opens, then upload it again.`
                : null;
        setLastFolder(folderId);
        if (text) {
            setProblem({ folder: folderId, text });
            el.value = '';
            return;
        }
        setProblem(null);
        upload.transform(() => ({ file, folder_id: folderId }));
        upload.post(route('ventures.documents.store', venture.slug), { forceFormData: true, preserveScroll: true, onFinish: () => (el.value = '') });
    };
    const serverError = upload.errors.file ?? upload.errors.folder_id;
    const missingFolders = REQUIRED_FOLDERS.filter((name) => !venture.folders.some((f) => f.name === name && f.documents.length > 0));

    return (
        <div className="space-y-5">
            <p className="text-muted-foreground text-sm">
                Files are private. Only you and your co-founders can open them for now. Up to {limits.maxMb} MB each:{' '}
                {limits.extensions.join(', ').toUpperCase()}.
            </p>
            <p className="text-sm">
                Before you send it to HQ, add at least one document to each of Company, Financial, Legal and Intellectual property.
            </p>
            <ul className="space-y-3">
                {venture.folders.map((f) => (
                    <li key={f.id} className="rounded-lg border">
                        <div className="flex items-center justify-between gap-2 border-b px-3 py-2">
                            <span className="min-w-0">
                                <span className="flex flex-wrap items-center gap-2 font-medium">
                                    {f.name}
                                    {REQUIRED_FOLDERS.includes(f.name) &&
                                        (f.documents.length > 0 ? (
                                            <span className="rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-medium text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200">
                                                Done
                                            </span>
                                        ) : (
                                            <span className="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-900 dark:bg-amber-950 dark:text-amber-200">
                                                Required
                                            </span>
                                        ))}
                                    {f.name === 'Team' && <span className="text-muted-foreground text-xs font-normal">Optional</span>}
                                </span>
                                {FOLDER_HINTS[f.name] && <span className="text-muted-foreground block text-xs">{FOLDER_HINTS[f.name]}</span>}
                            </span>
                            <label className="hover:bg-muted inline-flex min-h-11 cursor-pointer items-center gap-2 rounded-md px-3 text-sm font-medium">
                                <Upload className="size-4" aria-hidden /> Upload
                                <input
                                    type="file"
                                    className="sr-only"
                                    accept={limits.extensions.map((x) => `.${x}`).join(',')}
                                    disabled={upload.processing}
                                    onChange={(e) => send(f.id, e.target)}
                                    aria-label={`Upload to ${f.name}`}
                                />
                            </label>
                        </div>
                        {(problem?.folder === f.id || (serverError && lastFolder === f.id)) && (
                            <p role="alert" className="border-b bg-red-50 px-3 py-2 text-sm text-red-800 dark:bg-red-950/40 dark:text-red-200">
                                {problem?.folder === f.id ? problem.text : serverError}
                            </p>
                        )}
                        {f.documents.length === 0 ? (
                            <p className="text-muted-foreground px-3 py-3 text-sm">No files yet.</p>
                        ) : (
                            <ul className="divide-y">
                                {f.documents.map((d) => (
                                    <li key={d.id} className="flex flex-wrap items-center gap-3 px-3 py-2 text-sm">
                                        <FileText className="text-muted-foreground size-4 shrink-0" aria-hidden />
                                        <span className="min-w-0 flex-1 truncate">
                                            {d.name}
                                            {d.review === 'verified' && (
                                                <span className="ml-2 rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-medium text-emerald-800">
                                                    Verified by HQ
                                                </span>
                                            )}
                                            {d.review === 'resubmit' && (
                                                <span className="mt-1 block text-xs font-medium text-red-700 dark:text-red-300">
                                                    HQ needs a new file: {d.reviewNote}
                                                </span>
                                            )}
                                        </span>
                                        <span className="text-muted-foreground hidden text-xs sm:inline">
                                            {fileSize(d.size)} · {d.uploadedAt}
                                        </span>
                                        <Button asChild size="icon" variant="ghost" aria-label={`Download ${d.name}`}>
                                            <a href={d.url}>
                                                <Download className="size-4" />
                                            </a>
                                        </Button>
                                        <Button
                                            size="icon"
                                            variant="ghost"
                                            aria-label={`Delete ${d.name}`}
                                            onClick={async () =>
                                                (await askConfirm(`Delete ${d.name}?`, { destructive: true })) &&
                                                router.delete(route('ventures.documents.destroy', d.id), { preserveScroll: true })
                                            }
                                        >
                                            <Trash2 className="size-4" />
                                        </Button>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </li>
                ))}
            </ul>
            {serverError && lastFolder === null && <InputError message={serverError} />}
            <InputError message={errors.submit} />
            {draft && missingFolders.length > 0 && (
                <p className="text-sm font-medium text-amber-800 dark:text-amber-300">Still needed: a document in {missingFolders.join(', ')}.</p>
            )}
            {draft && (
                <p className="text-muted-foreground text-sm">
                    When you submit, your venture goes to Grassroots Enterprise HQ. A reviewer checks the company details and documents, usually
                    within 7 days, and tells you here and on WhatsApp.
                </p>
            )}
            <div className="flex justify-between">
                <Button asChild variant="ghost">
                    <Link href={route('ventures.setup', [venture.slug, 'people'])}>Back</Link>
                </Button>
                {draft ? (
                    <Button
                        disabled={missingFolders.length > 0}
                        title={missingFolders.length > 0 ? `Add a document to ${missingFolders.join(', ')} first` : undefined}
                        onClick={() => router.post(route('ventures.submit', venture.slug))}
                    >
                        Send to HQ for review
                    </Button>
                ) : (
                    <Button asChild variant="outline">
                        <Link href={route('ventures.index')}>Done</Link>
                    </Button>
                )}
            </div>
        </div>
    );
}

export default function VentureSetup(props: Props) {
    const { step, steps, venture } = props;
    const current = steps.indexOf(step);

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Ventures', href: '/ventures' },
                { title: venture?.name ?? 'Register', href: venture ? `/ventures/${venture.slug}/setup/company` : '/ventures/create' },
            ]}
        >
            <Head title={venture ? `${venture.name} · ${STEP_LABELS[step]}` : 'Register venture'} />
            <div className="mx-auto w-full max-w-3xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow={`Step ${current + 1} of ${steps.length}`}
                    title={venture ? venture.name : 'Register your venture'}
                    actions={
                        venture && (
                            <Badge
                                variant={
                                    venture.status === 'draft' ? 'neutral' : ['approved', 'live'].includes(venture.status) ? 'success' : 'warning'
                                }
                            >
                                {venture.statusLabel}
                            </Badge>
                        )
                    }
                />
                {venture?.payUrl && (
                    <div className="flex flex-wrap items-center gap-3 rounded-xl border border-emerald-300 bg-emerald-50 p-4 text-sm text-emerald-950 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-100">
                        <p className="flex-1">
                            <strong className="block">HQ approved {venture.name}.</strong>
                            The Grow tab is open. Pay the listing package so matched investors can see your pitch.
                        </p>
                        <Link href={venture.payUrl} className="bg-primary text-primary-foreground rounded-lg px-4 py-2 font-semibold">
                            Pay the listing package
                        </Link>
                    </div>
                )}
                {venture && <VentureTabs slug={venture.slug} current="setup" />}
                <ol className="grid grid-cols-3 gap-2" aria-label="Steps">
                    {steps.map((s, i) => {
                        const reachable = venture !== null;
                        const content = (
                            <>
                                <span
                                    className={cn(
                                        'grid size-6 shrink-0 place-items-center rounded-full text-xs',
                                        i < current ? 'bg-primary text-primary-foreground' : 'bg-muted',
                                    )}
                                >
                                    {i < current ? <Check className="size-3.5" /> : i + 1}
                                </span>
                                <span className="truncate">{STEP_LABELS[s]}</span>
                            </>
                        );
                        const cls = cn(
                            'flex min-h-11 items-center gap-2 rounded-lg border px-3 text-sm',
                            s === step ? 'border-primary bg-primary/5 font-medium' : 'text-muted-foreground',
                        );
                        return (
                            <li key={s} aria-current={s === step ? 'step' : undefined}>
                                {reachable ? (
                                    <Link href={route('ventures.setup', [venture.slug, s])} className={cls}>
                                        {content}
                                    </Link>
                                ) : (
                                    <div className={cls}>{content}</div>
                                )}
                            </li>
                        );
                    })}
                </ol>
                <div className="bg-card rounded-xl border p-4 md:p-6">
                    {step === 'company' && <CompanyStep {...props} />}
                    {step === 'people' && venture && <PeopleStep venture={venture} />}
                    {step === 'documents' && venture && props.limits && <DocumentsStep venture={venture} limits={props.limits} />}
                </div>
            </div>
        </AppLayout>
    );
}
