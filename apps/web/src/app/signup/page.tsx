import { AuthForm } from "@/components/AuthForm";

export const metadata = { title: "Join" };

export default function SignupPage() {
  return <div className="page narrow"><AuthForm mode="signup" /></div>;
}
