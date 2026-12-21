import { Head } from '@inertiajs/react';
import ProfileForm, {
    type ProfileData,
} from '@/components/profile/profile-form';
import { Card, CardContent, CardHeader } from '@/components/ui/card';
import { useLanguage } from '@/lib/language';

export default function EditProfile({ profile }: { profile: ProfileData }) {
    const { messages } = useLanguage();
    const text = messages.profile;

    return (
        <>
            <Head title={text.editTitle} />
            <main className="mx-auto w-full max-w-4xl flex-1 p-4 pt-8 sm:p-6 sm:pt-10 lg:p-8 lg:pt-12">
                <Card>
                    <CardHeader>
                        <h1 className="text-2xl font-semibold">
                            {text.editTitle}
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            {text.description}
                        </p>
                    </CardHeader>
                    <CardContent>
                        <ProfileForm action="edit" profile={profile} />
                        <p className="mt-6 text-sm text-muted-foreground">
                            {text.privacyNote}
                        </p>
                    </CardContent>
                </Card>
            </main>
        </>
    );
}
