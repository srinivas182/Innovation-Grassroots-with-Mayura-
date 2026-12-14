import AuthBrandLayout, { type AuthBrandLayoutProps } from '@/layouts/auth/auth-brand-layout';

/** S20 Every sign-in, sign-up, password and code screen uses the branded split layout. */
export default function AuthLayout(props: AuthBrandLayoutProps) {
    return <AuthBrandLayout {...props} />;
}
