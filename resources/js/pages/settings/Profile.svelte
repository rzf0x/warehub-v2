<script module lang="ts">
    import { edit } from '@/routes/profile';

    export const layout = {
        breadcrumbs: [
            {
                title: 'Profile settings',
                href: edit(),
            },
        ],
    };
</script>

<script lang="ts">
    import { page, router } from '@inertiajs/svelte';
    import { Camera, Trash2 } from '@lucide/svelte';
    import AppHead from '@/components/AppHead.svelte';
    import DeleteUser from '@/components/DeleteUser.svelte';
    import Heading from '@/components/Heading.svelte';
    import InputError from '@/components/InputError.svelte';
    import TextLink from '@/components/TextLink.svelte';
    import { Button } from '@/components/ui/button';
    import { Input } from '@/components/ui/input';
    import { Label } from '@/components/ui/label';
    import { send } from '@/routes/verification';

    const user = $derived(
        page.props.auth.user as {
            name: string;
            email: string;
            avatar_url?: string | null;
            email_verified_at?: string | null;
        },
    );

    let name = $state('');
    let email = $state('');
    let avatarFile = $state<File | null>(null);
    let avatarPreview = $state<string | null>(null);
    let removeAvatar = $state(false);
    let fileInputEl = $state<HTMLInputElement | null>(null);
    let processing = $state(false);
    let errors = $state<Record<string, string>>({});

    $effect(() => {
        name = user.name ?? '';
        email = user.email ?? '';
    });

    const displayedAvatar = $derived(
        removeAvatar ? null : (avatarPreview ?? user.avatar_url ?? null),
    );

    function handleFileChange(event: Event) {
        const target = event.currentTarget as HTMLInputElement;
        const file = target.files?.[0] ?? null;
        if (!file) return;

        avatarFile = file;
        removeAvatar = false;

        if (avatarPreview && avatarPreview.startsWith('blob:')) {
            URL.revokeObjectURL(avatarPreview);
        }
        avatarPreview = URL.createObjectURL(file);
    }

    function handleRemovePhoto() {
        avatarFile = null;
        if (avatarPreview && avatarPreview.startsWith('blob:')) {
            URL.revokeObjectURL(avatarPreview);
        }
        avatarPreview = null;
        removeAvatar = true;
        if (fileInputEl) {
            fileInputEl.value = '';
        }
    }

    function handleSubmit(event: Event) {
        event.preventDefault();
        if (processing) return;

        processing = true;
        errors = {};

        router.post(
            '/settings/profile',
            {
                _method: 'patch',
                name,
                email,
                avatar: avatarFile,
                remove_avatar: removeAvatar ? 1 : 0,
            },
            {
                forceFormData: true,
                preserveScroll: true,
                onSuccess: () => {
                    avatarFile = null;
                    if (avatarPreview && avatarPreview.startsWith('blob:')) {
                        URL.revokeObjectURL(avatarPreview);
                    }
                    avatarPreview = null;
                    removeAvatar = false;
                    if (fileInputEl) {
                        fileInputEl.value = '';
                    }
                },
                onError: (errs) => {
                    errors = errs;
                },
                onFinish: () => {
                    processing = false;
                },
            },
        );
    }
</script>

<AppHead title="Profile settings" />

<h1 class="sr-only">Profile settings</h1>

<div class="flex flex-col space-y-6">
    <Heading
        variant="small"
        title="Profile"
        description="Update your photo, name, and email address"
    />

    <form onsubmit={handleSubmit} class="space-y-6">
        <!-- Photo Profile Upload -->
        <div class="grid gap-3">
            <Label for="avatar">Foto Profil</Label>
            <div class="flex flex-wrap items-center gap-4">
                {#if displayedAvatar}
                    <img
                        src={displayedAvatar}
                        alt={user.name}
                        class="h-20 w-20 rounded-2xl object-cover ring-2 ring-slate-200 dark:ring-slate-700"
                    />
                {:else}
                    <div
                        class="flex h-20 w-20 items-center justify-center rounded-2xl bg-indigo-100 text-2xl font-bold text-indigo-700 dark:bg-indigo-950 dark:text-indigo-300"
                    >
                        {user.name?.charAt(0).toUpperCase() ?? 'U'}
                    </div>
                {/if}

                <div class="flex flex-col gap-2">
                    <div class="flex flex-wrap items-center gap-2">
                        <input
                            bind:this={fileInputEl}
                            id="avatar"
                            type="file"
                            name="avatar"
                            accept="image/jpeg,image/png,image/webp"
                            class="hidden"
                            onchange={handleFileChange}
                        />
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onclick={() => fileInputEl?.click()}
                        >
                            <Camera class="mr-1.5 h-4 w-4" />
                            {displayedAvatar ? 'Ganti Foto' : 'Upload Foto'}
                        </Button>

                        {#if displayedAvatar}
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                class="text-rose-600 hover:bg-rose-50 hover:text-rose-700 dark:hover:bg-rose-950/50"
                                onclick={handleRemovePhoto}
                            >
                                <Trash2 class="mr-1.5 h-4 w-4" />
                                Hapus Foto
                            </Button>
                        {/if}
                    </div>
                    <p class="text-xs text-muted-foreground">
                        Format JPG, PNG, atau WEBP (maks. 2MB). Foto lama otomatis dihapus saat diganti.
                    </p>
                </div>
            </div>
            <InputError class="mt-1" message={errors.avatar} />
        </div>

        <div class="grid gap-2">
            <Label for="name">Name</Label>
            <Input
                id="name"
                name="name"
                class="mt-1 block w-full"
                bind:value={name}
                required
                autocomplete="name"
                placeholder="Full name"
            />
            <InputError class="mt-2" message={errors.name} />
        </div>

        <div class="grid gap-2">
            <Label for="email">Email address</Label>
            <Input
                id="email"
                type="email"
                name="email"
                class="mt-1 block w-full"
                bind:value={email}
                required
                autocomplete="username"
                placeholder="Email address"
            />
            <InputError class="mt-2" message={errors.email} />
        </div>

        {#if Boolean(page.props.mustVerifyEmail) && !user.email_verified_at}
            <div>
                <p class="-mt-4 text-sm text-muted-foreground">
                    Your email address is unverified.
                    <TextLink href={send()} as="button">
                        Click here to re-send the verification email.
                    </TextLink>
                </p>

                {#if page.props.status === 'verification-link-sent'}
                    <div class="mt-2 text-sm font-medium text-green-600">
                        A new verification link has been sent to your email
                        address.
                    </div>
                {/if}
            </div>
        {/if}

        <div class="flex items-center gap-4">
            <Button
                type="submit"
                disabled={processing}
                data-test="update-profile-button"
            >
                {processing ? 'Saving...' : 'Save'}
            </Button>
        </div>
    </form>
</div>

<DeleteUser />
