import os
import sys

def write_directory_contents_to_file(directory_path, output_file):
    try:
        # List all files and directories in the given directory
        contents = os.listdir(directory_path)
        
        # Write the contents to the output file
        with open(output_file, 'w') as f:
            for item in contents:
                f.write(item + '\\n')
        print(f"Directory contents written to {output_file}")
    except Exception as e:
        print(f"Error: {e}")

if __name__ == "__main__":
    # Use the directory path provided as argument or current directory by default
    if len(sys.argv) > 1:
        dir_path = sys.argv[1]
    else:
        dir_path = os.getcwd()
    
    output_filename = "directory_contents.txt"
    write_directory_contents_to_file(dir_path, output_filename)
