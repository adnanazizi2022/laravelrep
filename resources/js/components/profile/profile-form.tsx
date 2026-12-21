import { Form } from '@inertiajs/react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useLanguage } from '@/lib/language';
import { store, update } from '@/routes/member-profile';

export type ProfileData = {
    full_name: string;
    gender: 'female' | 'male' | 'other';
    date_of_birth: string;
    country: string;
    city: string;
    education: string | null;
    occupation: string | null;
    marital_status: 'never_married' | 'divorced' | 'widowed';
    bio: string | null;
    completion: number;
};

type ProfileFormProps = {
    action: 'create' | 'edit';
    profile?: ProfileData | null;
};

export default function ProfileForm({
    action,
    profile = null,
}: ProfileFormProps) {
    const { messages } = useLanguage();
    const text = messages.profile;

    return (
        <Form
            action={action === 'create' ? store.url() : update.url()}
            method={action === 'create' ? 'post' : 'patch'}
            options={{ preserveScroll: true }}
            className="space-y-6"
        >
            {({ processing, errors }) => (
                <>
                    <div className="grid gap-5 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="full_name">{text.fullName}</Label>
                            <Input
                                id="full_name"
                                name="full_name"
                                defaultValue={profile?.full_name ?? ''}
                                autoComplete="name"
                                required
                            />
                            <InputError message={errors.full_name} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="gender">{text.gender}</Label>
                            <select
                                id="gender"
                                name="gender"
                                defaultValue={profile?.gender ?? ''}
                                required
                                className="h-10 w-full rounded-xl border border-input bg-background px-3 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/50 disabled:cursor-not-allowed disabled:opacity-50"
                            >
                                <option value="" disabled>
                                    {text.selectOption}
                                </option>
                                <option value="female">{text.female}</option>
                                <option value="male">{text.male}</option>
                                <option value="other">{text.other}</option>
                            </select>
                            <InputError message={errors.gender} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="date_of_birth">
                                {text.dateOfBirth}
                            </Label>
                            <Input
                                id="date_of_birth"
                                name="date_of_birth"
                                type="date"
                                defaultValue={profile?.date_of_birth ?? ''}
                                required
                                autoComplete="bday"
                            />
                            <InputError message={errors.date_of_birth} />
                            <p className="text-sm text-muted-foreground">
                                {text.minimumAge}
                            </p>
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="country">{text.country}</Label>
                            <Input
                                id="country"
                                name="country"
                                defaultValue={profile?.country ?? ''}
                                autoComplete="country-name"
                                required
                            />
                            <InputError message={errors.country} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="city">{text.city}</Label>
                            <Input
                                id="city"
                                name="city"
                                defaultValue={profile?.city ?? ''}
                                autoComplete="address-level1"
                                required
                            />
                            <InputError message={errors.city} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="education">
                                {text.education}{' '}
                                <span className="text-muted-foreground">
                                    ({text.optional})
                                </span>
                            </Label>
                            <Input
                                id="education"
                                name="education"
                                defaultValue={profile?.education ?? ''}
                            />
                            <InputError message={errors.education} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="occupation">
                                {text.occupation}{' '}
                                <span className="text-muted-foreground">
                                    ({text.optional})
                                </span>
                            </Label>
                            <Input
                                id="occupation"
                                name="occupation"
                                defaultValue={profile?.occupation ?? ''}
                            />
                            <InputError message={errors.occupation} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="marital_status">
                                {text.maritalStatus}
                            </Label>
                            <select
                                id="marital_status"
                                name="marital_status"
                                defaultValue={profile?.marital_status ?? ''}
                                required
                                className="h-10 w-full rounded-xl border border-input bg-background px-3 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/50 disabled:cursor-not-allowed disabled:opacity-50"
                            >
                                <option value="" disabled>
                                    {text.selectOption}
                                </option>
                                <option value="never_married">
                                    {text.neverMarried}
                                </option>
                                <option value="divorced">
                                    {text.divorced}
                                </option>
                                <option value="widowed">{text.widowed}</option>
                            </select>
                            <InputError message={errors.marital_status} />
                        </div>
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="bio">
                            {text.bio}{' '}
                            <span className="text-muted-foreground">
                                ({text.optional})
                            </span>
                        </Label>
                        <textarea
                            id="bio"
                            name="bio"
                            defaultValue={profile?.bio ?? ''}
                            maxLength={1000}
                            rows={5}
                            className="min-h-32 w-full rounded-xl border border-input bg-background px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/50 disabled:cursor-not-allowed disabled:opacity-50"
                        />
                        <InputError message={errors.bio} />
                    </div>

                    <div className="flex flex-wrap items-center gap-3">
                        <Button disabled={processing}>
                            {processing ? text.saving : text.save}
                        </Button>
                    </div>
                </>
            )}
        </Form>
    );
}
